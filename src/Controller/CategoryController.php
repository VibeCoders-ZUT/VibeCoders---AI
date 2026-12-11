<?php

namespace App\Controller;

use App\Entity\Category;
use App\Entity\User;
use App\Repository\CategoryRepository;
use App\Repository\ObservationRepository;
use App\Security\Voter\OwnerVoter;
use App\Service\CategoryService;
use App\Service\FormValidationException;
use App\Service\ObservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class CategoryController extends AbstractController
{
    #[Route('/dashboard/categories', name: 'app_categories', methods: ['GET', 'POST'])]
    public function index(
        #[CurrentUser] User $user,
        Request $request,
        CategoryRepository $categoryRepository,
        CategoryService $categoryService
    ): Response {
        $name = '';
        $error = null;
        $fieldErrors = [];

        if ($request->isMethod('POST')) {
            $name = $request->request->getString('name');

            if (!$this->isCsrfTokenValid('category_create', $request->request->getString('_csrf_token'))) {
                $error = 'form.expired';
            } else {
                try {
                    $categoryService->createCategory($user, $name);
                    $this->addFlash('category_success', 'category.created');

                    return $this->redirectToRoute('app_categories', status: Response::HTTP_SEE_OTHER);
                } catch (FormValidationException $exception) {
                    $fieldErrors = $exception->errors;
                }
            }
        }

        $editingId = $request->query->getInt('edit');
        $hasErrors = $error !== null || $fieldErrors !== [];

        return $this->render('category/index.html.twig', [
            'summaries' => $categoryRepository->findSummariesByUser($user),
            'name' => $name,
            'error' => $error,
            'field_errors' => $fieldErrors,
            'editing_id' => $editingId > 0 ? $editingId : null,
            'rename_value' => null,
            'rename_error' => null,
        ], $hasErrors ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }

    #[Route(
        '/dashboard/categories/{id}/rename',
        name: 'app_category_rename',
        requirements: ['id' => '\d+'],
        methods: ['POST']
    )]
    public function rename(
        int $id,
        #[CurrentUser] User $user,
        Request $request,
        CategoryRepository $categoryRepository,
        ObservationRepository $observationRepository,
        CategoryService $categoryService,
        ObservationService $observationService
    ): Response {
        $category = $categoryRepository->find($id);
        if (!$category instanceof Category) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(OwnerVoter::EDIT, $category);

        $fromObservations = $request->request->getString('return_to') === 'observations';
        $newName = $request->request->getString('name');
        $csrfId = 'category_rename_' . $category->getId();
        $renameError = null;

        if (!$this->isCsrfTokenValid($csrfId, $request->request->getString('_csrf_token'))) {
            $renameError = 'form.expired';
        } else {
            try {
                $categoryService->renameCategory($category, $user, $newName);
                $this->addFlash('category_success', 'category.renamed');

                if ($fromObservations) {
                    return $this->redirectToRoute(
                        'app_category_observations',
                        ['id' => $category->getId()],
                        Response::HTTP_SEE_OTHER
                    );
                }

                return $this->redirectToRoute('app_categories', status: Response::HTTP_SEE_OTHER);
            } catch (FormValidationException $exception) {
                $renameError = $exception->errors['name'] ?? 'form.invalid_fields';
            }
        }

        if ($fromObservations) {
            $observations = $observationRepository->findChronologicalByCategory($category);

            return $this->render('observation/index.html.twig', [
                'category' => $category,
                'rows' => $observationService->buildRowsWithDeltas($observations),
                'date' => $observationService->todayDateString(),
                'value' => '',
                'error' => null,
                'field_errors' => [],
                'editing_observation_id' => null,
                'edit_date' => null,
                'edit_value' => null,
                'edit_errors' => [],
                'renaming_category' => true,
                'rename_value' => $newName,
                'rename_error' => $renameError,
            ], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        return $this->render('category/index.html.twig', [
            'summaries' => $categoryRepository->findSummariesByUser($user),
            'name' => '',
            'error' => null,
            'field_errors' => [],
            'editing_id' => $category->getId(),
            'rename_value' => $newName,
            'rename_error' => $renameError,
        ], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route(
        '/dashboard/categories/{id}/delete',
        name: 'app_category_delete',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST']
    )]
    public function delete(
        int $id,
        #[CurrentUser] User $user,
        Request $request,
        CategoryRepository $categoryRepository,
        ObservationRepository $observationRepository,
        CategoryService $categoryService
    ): Response {
        $category = $categoryRepository->find($id);
        if (!$category instanceof Category) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(OwnerVoter::DELETE, $category);

        $fromObservations = $request->query->getString('from') === 'observations';
        $csrfId = 'category_delete_' . $category->getId();
        $deleteError = null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid($csrfId, $request->request->getString('_csrf_token'))) {
                $deleteError = 'form.expired';
            } else {
                $categoryService->deleteCategory($category, $user);
                $this->addFlash('category_success', 'category.deleted');

                return $this->redirectToRoute('app_categories', status: Response::HTTP_SEE_OTHER);
            }
        }

        $observationCount = count($observationRepository->findChronologicalByCategory($category));
        $actionParams = ['id' => $category->getId()] + ($fromObservations ? ['from' => 'observations'] : []);

        return $this->render('category/delete.html.twig', [
            'category' => $category,
            'observation_count' => $observationCount,
            'csrf_id' => $csrfId,
            'delete_error' => $deleteError,
            'action_url' => $this->generateUrl('app_category_delete', $actionParams),
            'cancel_url' => $fromObservations
                ? $this->generateUrl('app_category_observations', ['id' => $category->getId()])
                : $this->generateUrl('app_categories'),
            'summaries' => $categoryRepository->findSummariesByUser($user),
            'name' => '',
            'error' => null,
            'field_errors' => [],
            'editing_id' => null,
            'rename_value' => null,
            'rename_error' => null,
        ], $deleteError !== null ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }
}
