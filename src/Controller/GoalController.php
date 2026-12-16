<?php

namespace App\Controller;

use App\Entity\Goal;
use App\Entity\User;
use App\Repository\CategoryRepository;
use App\Repository\GoalRepository;
use App\Security\Voter\OwnerVoter;
use App\Service\FormValidationException;
use App\Service\GoalService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class GoalController extends AbstractController
{
    #[Route('/dashboard/goals', name: 'app_goals', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, GoalService $goalService): Response
    {
        return $this->render('goal/index.html.twig', [
            'goals' => $goalService->listForUser($user),
        ]);
    }

    #[Route('/dashboard/goals/new', name: 'app_goal_new', methods: ['GET', 'POST'])]
    public function new(
        #[CurrentUser] User $user,
        Request $request,
        GoalService $goalService,
        CategoryRepository $categoryRepository
    ): Response {
        // Adres ?category=ID podpowiada kategorię, np. po przejściu z jej obserwacji.
        $preselected = $request->query->all()['category'] ?? '';
        $values = ['category' => is_string($preselected) ? $preselected : '', 'target' => '', 'deadline' => ''];
        $error = null;
        $fieldErrors = [];

        if ($request->isMethod('POST')) {
            $values = $this->submittedValues($request);

            if (!$this->isCsrfTokenValid('goal_new', $request->request->getString('_csrf_token'))) {
                $error = 'form.expired';
            } else {
                try {
                    $goalService->createGoal($user, $values['category'], $values['target'], $values['deadline']);
                    $this->addFlash('goal_success', 'goal.created');

                    return $this->redirectToRoute('app_goals', status: Response::HTTP_SEE_OTHER);
                } catch (FormValidationException $exception) {
                    $fieldErrors = $exception->errors;
                }
            }
        }

        return $this->render('goal/form.html.twig', [
            'is_edit' => false,
            'goal' => null,
            'progress' => null,
            'categories' => $categoryRepository->findByUserOrdered($user),
            'action_url' => $this->generateUrl('app_goal_new'),
            'csrf_id' => 'goal_new',
            'values' => $values,
            'min_date' => $goalService->todayDateString(),
            'error' => $error,
            'field_errors' => $fieldErrors,
        ], $error !== null || $fieldErrors !== [] ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }

    #[Route(
        '/dashboard/goals/{id}/edit',
        name: 'app_goal_edit',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST']
    )]
    public function edit(
        int $id,
        #[CurrentUser] User $user,
        Request $request,
        GoalRepository $goalRepository,
        GoalService $goalService,
        CategoryRepository $categoryRepository
    ): Response {
        $goal = $goalRepository->find($id);
        if (!$goal instanceof Goal) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(OwnerVoter::EDIT, $goal);

        $csrfId = 'goal_edit_' . $goal->getId();
        $values = [
            'category' => (string) $goal->getCategory()?->getId(),
            'target' => $goalService->formatForInput((float) $goal->getTargetValue()),
            'deadline' => $goal->getDeadline()?->format('Y-m-d') ?? '',
        ];
        $error = null;
        $fieldErrors = [];

        if ($request->isMethod('POST')) {
            $values = $this->submittedValues($request);

            if (!$this->isCsrfTokenValid($csrfId, $request->request->getString('_csrf_token'))) {
                $error = 'form.expired';
            } else {
                try {
                    $goalService->updateGoal($goal, $user, $values['category'], $values['target'], $values['deadline']);
                    $this->addFlash('goal_success', 'goal.updated');

                    return $this->redirectToRoute('app_goals', status: Response::HTTP_SEE_OTHER);
                } catch (FormValidationException $exception) {
                    $fieldErrors = $exception->errors;
                }
            }
        }

        return $this->render('goal/form.html.twig', [
            'is_edit' => true,
            'goal' => $goal,
            'progress' => $goalService->buildProgress([$goal])[0],
            'categories' => $categoryRepository->findByUserOrdered($user),
            'action_url' => $this->generateUrl('app_goal_edit', ['id' => $goal->getId()]),
            'csrf_id' => $csrfId,
            'values' => $values,
            'min_date' => $goalService->todayDateString(),
            'error' => $error,
            'field_errors' => $fieldErrors,
        ], $error !== null || $fieldErrors !== [] ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }

    /**
     * GET pokazuje okno potwierdzenia nad listą celów, POST usuwa cel. Kategoria i jej obserwacje zostają (CEL-3).
     */
    #[Route(
        '/dashboard/goals/{id}/delete',
        name: 'app_goal_delete',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST']
    )]
    public function delete(
        int $id,
        #[CurrentUser] User $user,
        Request $request,
        GoalRepository $goalRepository,
        GoalService $goalService
    ): Response {
        $goal = $goalRepository->find($id);
        if (!$goal instanceof Goal) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(OwnerVoter::DELETE, $goal);

        $csrfId = 'goal_delete_' . $goal->getId();
        $error = null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid($csrfId, $request->request->getString('_csrf_token'))) {
                $error = 'form.expired';
            } else {
                $goalService->deleteGoal($goal, $user);
                $this->addFlash('goal_success', 'goal.deleted');

                return $this->redirectToRoute('app_goals', status: Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('goal/delete.html.twig', [
            'goals' => $goalService->listForUser($user),
            'goal' => $goal,
            'csrf_id' => $csrfId,
            'delete_error' => $error,
            'action_url' => $this->generateUrl('app_goal_delete', ['id' => $goal->getId()]),
            'cancel_url' => $this->generateUrl('app_goals'),
        ], $error !== null ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }

    /**
     * @return array{category: string, target: string, deadline: string}
     */
    private function submittedValues(Request $request): array
    {
        return [
            'category' => $request->request->getString('category'),
            'target' => $request->request->getString('target'),
            'deadline' => $request->request->getString('deadline'),
        ];
    }
}
