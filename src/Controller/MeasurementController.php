<?php

namespace App\Controller;

use App\Entity\Measurement;
use App\Entity\User;
use App\Repository\MeasurementRepository;
use App\Security\Voter\OwnerVoter;
use App\Service\FormValidationException;
use App\Service\MeasurementService;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class MeasurementController extends AbstractController
{
    #[Route('/dashboard/measurements', name: 'app_measurements', methods: ['GET', 'POST'])]
    public function index(
        #[CurrentUser] User $user,
        Request $request,
        MeasurementRepository $measurementRepository,
        MeasurementService $measurementService
    ): Response {
        $values = $measurementService->normalizeFormValues([], $measurementService->todayDateString());
        $error = null;
        $fieldErrors = [];
        $weightWarnings = [];
        $needsConfirmation = false;

        if ($request->isMethod('POST')) {
            $rawInput = $request->request->all();
            $values = $measurementService->normalizeFormValues($rawInput);
            $confirmUnusual = $request->request->getString('confirm_unusual') === '1';

            if (!$this->isCsrfTokenValid('measurement_create', $request->request->getString('_csrf_token'))) {
                $error = 'form.expired';
            } else {
                try {
                    $validated = $measurementService->validateInput($rawInput);
                    $weightWarnings = $measurementService->detectWeightWarnings(
                        $user,
                        $validated['date'],
                        $validated['weight']
                    );

                    if ($weightWarnings !== [] && !$confirmUnusual) {
                        $needsConfirmation = true;
                    } else {
                        $measurementService->createMeasurement($user, $rawInput);
                        $this->addFlash('measurement_success', 'measurement.created');

                        return $this->redirectToRoute('app_measurements', status: Response::HTTP_SEE_OTHER);
                    }
                } catch (FormValidationException $exception) {
                    $fieldErrors = $exception->errors;
                }
            }
        }

        [$fromStr, $toStr, $fromDate, $toDate] = $this->resolveDateFilters($request, $measurementService);
        $measurements = $measurementRepository->findByUser($user, $fromDate, $toDate);
        $latestWeight = $measurementRepository->findLatestWeightMeasurement($user);

        $hasErrors = $error !== null || $fieldErrors !== [];

        return $this->render('measurement/index.html.twig', [
            'values' => $values,
            'error' => $error,
            'field_errors' => $fieldErrors,
            'weight_warnings' => $weightWarnings,
            'needs_confirmation' => $needsConfirmation,
            'measurements' => $measurements,
            'filter_from' => $fromStr,
            'filter_to' => $toStr,
            'previous_weight' => $latestWeight?->getWeight(),
            'previous_weight_date' => $latestWeight?->getDate()?->format('d.m.Y'),
        ], $hasErrors ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }

    #[Route(
        '/dashboard/measurements/{id}/edit',
        name: 'app_measurement_edit',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST']
    )]
    public function edit(
        int $id,
        #[CurrentUser] User $user,
        Request $request,
        MeasurementRepository $measurementRepository,
        MeasurementService $measurementService
    ): Response {
        $measurement = $measurementRepository->find($id);
        if (!$measurement instanceof Measurement) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(OwnerVoter::EDIT, $measurement);

        $values = $measurementService->extractFormValues($measurement);
        $error = null;
        $fieldErrors = [];
        $weightWarnings = [];
        $needsConfirmation = false;
        $csrfId = 'measurement_edit_' . $measurement->getId();

        if ($request->isMethod('POST')) {
            $rawInput = $request->request->all();
            $values = $measurementService->normalizeFormValues($rawInput);
            $confirmUnusual = $request->request->getString('confirm_unusual') === '1';

            if (!$this->isCsrfTokenValid($csrfId, $request->request->getString('_csrf_token'))) {
                $error = 'form.expired';
            } else {
                try {
                    $validated = $measurementService->validateInput($rawInput);
                    $weightWarnings = $measurementService->detectWeightWarnings(
                        $user,
                        $validated['date'],
                        $validated['weight'],
                        $measurement->getId()
                    );

                    if ($weightWarnings !== [] && !$confirmUnusual) {
                        $needsConfirmation = true;
                    } else {
                        $measurementService->updateMeasurement($measurement, $user, $rawInput);
                        $this->addFlash('measurement_success', 'measurement.updated');

                        return $this->redirectToRoute('app_measurements', status: Response::HTTP_SEE_OTHER);
                    }
                } catch (FormValidationException $exception) {
                    $fieldErrors = $exception->errors;
                }
            }
        }

        $referenceDate = $measurementService->parseDate($values['date'])
            ?? $measurement->getDate()
            ?? new DateTimeImmutable('now');
        $previousWeight = $measurementRepository->findPreviousWeightMeasurement(
            $user,
            $referenceDate,
            $measurement->getId()
        );

        $hasErrors = $error !== null || $fieldErrors !== [];

        return $this->render('measurement/edit.html.twig', [
            'measurement' => $measurement,
            'csrf_id' => $csrfId,
            'values' => $values,
            'error' => $error,
            'field_errors' => $fieldErrors,
            'weight_warnings' => $weightWarnings,
            'needs_confirmation' => $needsConfirmation,
            'previous_weight' => $previousWeight?->getWeight(),
            'previous_weight_date' => $previousWeight?->getDate()?->format('d.m.Y'),
        ], $hasErrors ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }

    #[Route(
        '/dashboard/measurements/{id}/delete',
        name: 'app_measurement_delete',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST']
    )]
    public function delete(
        int $id,
        #[CurrentUser] User $user,
        Request $request,
        MeasurementRepository $measurementRepository,
        MeasurementService $measurementService
    ): Response {
        $measurement = $measurementRepository->find($id);
        if (!$measurement instanceof Measurement) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(OwnerVoter::DELETE, $measurement);

        $csrfId = 'measurement_delete_' . $measurement->getId();
        $deleteError = null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid($csrfId, $request->request->getString('_csrf_token'))) {
                $deleteError = 'form.expired';
            } else {
                $measurementService->deleteMeasurement($measurement, $user);
                $this->addFlash('measurement_success', 'measurement.deleted');

                return $this->redirectToRoute('app_measurements', status: Response::HTTP_SEE_OTHER);
            }
        }

        $latestWeight = $measurementRepository->findLatestWeightMeasurement($user);

        return $this->render('measurement/delete.html.twig', [
            'measurement' => $measurement,
            'csrf_id' => $csrfId,
            'delete_error' => $deleteError,
            'action_url' => $this->generateUrl('app_measurement_delete', ['id' => $measurement->getId()]),
            'cancel_url' => $this->generateUrl('app_measurements'),
            'values' => $measurementService->normalizeFormValues([], $measurementService->todayDateString()),
            'error' => null,
            'field_errors' => [],
            'weight_warnings' => [],
            'needs_confirmation' => false,
            'measurements' => $measurementRepository->findByUser($user),
            'filter_from' => '',
            'filter_to' => '',
            'previous_weight' => $latestWeight?->getWeight(),
            'previous_weight_date' => $latestWeight?->getDate()?->format('d.m.Y'),
        ], $deleteError !== null ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }

    /**
     * @return array{0: string, 1: string, 2: ?DateTimeImmutable, 3: ?DateTimeImmutable}
     */
    private function resolveDateFilters(Request $request, MeasurementService $measurementService): array
    {
        $fromStr = trim($request->query->getString('from'));
        $toStr = trim($request->query->getString('to'));

        $fromDate = $fromStr !== '' ? $measurementService->parseDate($fromStr) : null;
        $toDate = $toStr !== '' ? $measurementService->parseDate($toStr) : null;

        if ($fromDate !== null && $toDate !== null && $fromDate > $toDate) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
            [$fromStr, $toStr] = [$fromDate->format('Y-m-d'), $toDate->format('Y-m-d')];
        }

        return [$fromStr, $toStr, $fromDate, $toDate];
    }
}
