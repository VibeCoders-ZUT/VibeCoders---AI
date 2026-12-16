<?php

// GET pokazuje katalog, obsługuje filtrowanie i wybór. POST dodaje własne ćwiczenie.
namespace App\Controller;

use App\Entity\User;
use App\Service\ExerciseService;
use App\Service\FormValidationException;
use Collator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class ExerciseController extends AbstractController
{
    #[Route('/dashboard/exercises', name: 'app_exercises', methods: ['GET', 'POST'])]
    public function catalog(#[CurrentUser] User $user, Request $request, ExerciseService $service): Response
    {
        $name = '';
        $muscleGroup = '';
        $error = null;
        $fieldErrors = [];

        if ($request->isMethod('POST')) {
            $name = $request->request->getString('name');
            $muscleGroup = $request->request->getString('muscle_group');

            if (!$this->isCsrfTokenValid('create_exercise', $request->request->getString('_csrf_token'))) {
                $error = 'form.expired';
            } else {
                try {
                    $exercise = $service->createCustomExercise($user, $name, $muscleGroup);
                    $this->addFlash('exercise_created', 'exercise.created');

                    return $this->redirectToRoute(
                        'app_exercises',
                        ['exercise' => $exercise->getId(), '_fragment' => 'exercise-selection'],
                        Response::HTTP_SEE_OTHER
                    );
                } catch (FormValidationException $exception) {
                    $fieldErrors = $exception->errors;
                } catch (\InvalidArgumentException $exception) {
                    $error = $exception->getMessage();
                }
            }
        }

        $search = trim($request->query->getString('q'));
        $group = trim($request->query->getString('group'));
        $selectionId = $request->query->getInt('exercise');
        $catalog = $service->getAvailableExercises($user);
        $selection = null;
        $groups = [];

        foreach ($catalog as $exercise) {
            if ($exercise->getId() === $selectionId) {
                $selection = $exercise;
            }
            if ($exercise->getMuscleGroup() !== null) {
                $groups[] = $exercise->getMuscleGroup();
            }
        }

        if ($selectionId !== 0 && $selection === null) {
            throw $this->createNotFoundException();
        }

        $groups = array_values(array_unique($groups));
        (new Collator('pl_PL'))->sort($groups);

        return $this->render('dashboard/exercise_catalog.html.twig', [
            'exercises' => $search === '' && $group === ''
                ? $catalog
                : $service->getAvailableExercises($user, $search, $group !== '' ? $group : null),
            'groups' => $groups,
            'search' => $search,
            'group' => $group,
            'selection' => $selection,
            'name' => $name,
            'muscle_group' => $muscleGroup,
            'error' => $error,
            'field_errors' => $fieldErrors,
        ], $error || $fieldErrors ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }
}
