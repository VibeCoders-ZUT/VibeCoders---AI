<?php

namespace App\Controller;

use App\Service\DateRangeService;
use App\Service\ObservationVisualizationService;
use InvalidArgumentException;
use App\Entity\Category;
use App\Entity\Observation;
use App\Entity\User;
use App\Repository\CategoryRepository;
use App\Repository\ObservationRepository;
use App\Security\Voter\OwnerVoter;
use App\Service\FormValidationException;
use App\Service\ObservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class ObservationController extends AbstractController
{
    #[Route(
        '/dashboard/categories/{id}/observations',
        name: 'app_category_observations',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST']
    )]
    public function index(
        int $id,
        #[CurrentUser] User $user,
        Request $request,
        CategoryRepository $categoryRepository,
        ObservationRepository $observationRepository,
        ObservationService $observationService,
        DateRangeService $dateRangeService,
        ObservationVisualizationService $visualizationService
    ): Response {
        $category = $categoryRepository->find($id);
        if (!$category instanceof Category) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(OwnerVoter::VIEW, $category);

        $date = $observationService->todayDateString();
        $value = '';
        $error = null;
        $fieldErrors = [];
        $csrfId = 'observation_create_' . $category->getId();

        if ($request->isMethod('POST')) {
            $date = $request->request->getString('date');
            $value = $request->request->getString('value');

            if (!$this->isCsrfTokenValid($csrfId, $request->request->getString('_csrf_token'))) {
                $error = 'form.expired';
            } else {
                try {
                    $observationService->createObservation($category, $user, $date, $value);
                    $this->addFlash('observation_success', 'observation.created');

                    return $this->redirectToRoute(
                        'app_category_observations',
                        ['id' => $category->getId()],
                        Response::HTTP_SEE_OTHER
                    );
                } catch (FormValidationException $exception) {
                    $fieldErrors = $exception->errors;
                }
            }
        }

        $from = $request->query->getString('from');
        $to = $request->query->getString('to');
        $filterError = null;
        $rawIds = $request->query->all()['observations'] ?? [];
        $selectedIds = [];

        if (is_array($rawIds)) {
            foreach ($rawIds as $rawId) {
                if (is_string($rawId) && ctype_digit($rawId)) {
                    $idValue = (int) $rawId;

                    if ($idValue > 0) {
                        $selectedIds[] = $idValue;
                    }
                }
            }
        }

        $selectedIds = array_values(array_unique($selectedIds));
        try {
            $range = $dateRangeService->parse($from, $to);

            $visualization = $visualizationService->getVisualization(
                $user,
                $category,
                $range['from'],
                $range['to'],
                $selectedIds
            );
        } catch (InvalidArgumentException $exception) {
            $filterError = $exception->getMessage();

            $visualization = [
                'rows' => [],
                'points' => [],
                'chart' => null,
                'total' => 0,
                'has_data' => false,
            'available_observations' => [],
            ];
        }
        $editingObservationId = $request->query->getInt('edit');
        $renamingCategory = $request->query->getString('rename') === '1';
        $hasErrors = $error !== null || $fieldErrors !== [];

        return $this->render('observation/index.html.twig', [
            'category' => $category,
            'rows' => $visualization['rows'],
            'chart' => $visualization['chart'],
            'points' => $visualization['points'],
            'available_observations' => $visualization['available_observations'],
            'selected_ids' => $selectedIds,
            'filter_from' => $from,
            'filter_to' => $to,
            'filter_error' => $filterError,
            'date' => $date,
            'value' => $value,
            'error' => $error,
            'field_errors' => $fieldErrors,
            'editing_observation_id' => $editingObservationId > 0 ? $editingObservationId : null,
            'edit_date' => null,
            'edit_value' => null,
            'edit_errors' => [],
            'renaming_category' => $renamingCategory,
            'rename_value' => null,
            'rename_error' => null,
        ], $hasErrors ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }

    #[Route(
        '/dashboard/observations/{id}/edit',
        name: 'app_observation_edit',
        requirements: ['id' => '\d+'],
        methods: ['POST']
    )]
    public function editInline(
        int $id,
        #[CurrentUser] User $user,
        Request $request,
        ObservationRepository $observationRepository,
        ObservationService $observationService
    ): Response {
        $observation = $observationRepository->find($id);
        if (!$observation instanceof Observation || $observation->getCategory() === null) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(OwnerVoter::EDIT, $observation);

        $category = $observation->getCategory();
        $date = $request->request->getString('date');
        $value = $request->request->getString('value');
        $csrfId = 'observation_edit_' . $observation->getId();
        $editErrors = [];

        if (!$this->isCsrfTokenValid($csrfId, $request->request->getString('_csrf_token'))) {
            $editErrors['form'] = 'form.expired';
        } else {
            try {
                $observationService->updateObservation($observation, $user, $date, $value);
                $this->addFlash('observation_success', 'observation.updated');

                return $this->redirectToRoute(
                    'app_category_observations',
                    ['id' => $category->getId()],
                    Response::HTTP_SEE_OTHER
                );
            } catch (FormValidationException $exception) {
                $editErrors = $exception->errors;
            }
        }

        $observations = $observationRepository->findChronologicalByCategory($category);

        return $this->render('observation/index.html.twig', [
            'category' => $category,
            'rows' => $observationService->buildRowsWithDeltas($observations),
            'date' => $observationService->todayDateString(),
            'value' => '',
            'error' => null,
            'field_errors' => [],
            'editing_observation_id' => $observation->getId(),
            'edit_date' => $date,
            'edit_value' => $value,
            'edit_errors' => $editErrors,
            'renaming_category' => false,
            'rename_value' => null,
            'rename_error' => null,

        ], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route(
        '/dashboard/observations/{id}/delete',
        name: 'app_observation_delete',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST']
    )]
    public function delete(
        int $id,
        #[CurrentUser] User $user,
        Request $request,
        ObservationRepository $observationRepository,
        ObservationService $observationService
    ): Response {
        $observation = $observationRepository->find($id);
        if (!$observation instanceof Observation || $observation->getCategory() === null) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(OwnerVoter::DELETE, $observation);

        $category = $observation->getCategory();
        $csrfId = 'observation_delete_' . $observation->getId();
        $deleteError = null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid($csrfId, $request->request->getString('_csrf_token'))) {
                $deleteError = 'form.expired';
            } else {
                $observationService->deleteObservation($observation, $user);
                $this->addFlash('observation_success', 'observation.deleted');

                return $this->redirectToRoute(
                    'app_category_observations',
                    ['id' => $category->getId()],
                    Response::HTTP_SEE_OTHER
                );
            }
        }

        $observations = $observationRepository->findChronologicalByCategory($category);

        return $this->render('observation/delete.html.twig', [
            'observation' => $observation,
            'category' => $category,
            'csrf_id' => $csrfId,
            'delete_error' => $deleteError,
            'action_url' => $this->generateUrl('app_observation_delete', ['id' => $observation->getId()]),
            'cancel_url' => $this->generateUrl('app_category_observations', ['id' => $category->getId()]),
            'rows' => $observationService->buildRowsWithDeltas($observations),
            'date' => $observationService->todayDateString(),
            'value' => '',
            'error' => null,
            'field_errors' => [],
            'editing_observation_id' => null,
            'edit_date' => null,
            'edit_value' => null,
            'edit_errors' => [],
            'renaming_category' => false,
            'rename_value' => null,
            'rename_error' => null,
        ], $deleteError !== null ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }
}
