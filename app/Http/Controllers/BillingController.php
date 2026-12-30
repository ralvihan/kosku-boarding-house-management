<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\BillingService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class BillingController extends Controller
{
    public function page(Request $request, int $kosId, BillingService $billing): InertiaResponse
    {
        $user = $this->user($request);

        return Inertia::render('Billing', [
            'kosId' => $kosId,
            'invoices' => $billing->invoices($kosId, $user),
            'payments' => $billing->payments($kosId, $user),
            'adjustments' => $billing->adjustments($kosId, $user),
            'role' => DB::table('kos_members')
                ->where('kos_id', $kosId)
                ->where('user_id', $user->id)
                ->value('role'),
        ]);
    }

    public function invoices(Request $request, int $kosId, BillingService $billing): JsonResponse
    {
        $input = $request->validate([
            'status' => ['nullable', 'in:unpaid,pending_verification,partial,paid,waived,cancelled,overdue'],
            'tenancy_status' => ['nullable', 'in:active,ended'],
        ]);

        return response()->json(['data' => $billing->invoices(
            $kosId,
            $this->user($request),
            $input['status'] ?? null,
            $input['tenancy_status'] ?? 'active',
        )]);
    }

    public function generate(Request $request, int $kosId, BillingService $billing): JsonResponse
    {
        $input = $request->validate(['period' => ['required', 'date_format:Y-m']]);

        return response()->json([
            'data' => ['created' => $billing->generate($kosId, $this->user($request), $input['period'])],
        ]);
    }

    public function adjustInvoice(Request $request, int $kosId, int $invoiceId, BillingService $billing): JsonResponse
    {
        $input = $request->validate([
            'type' => ['required', 'in:extend,reduce,waive'],
            'amount' => ['nullable', 'integer', 'min:0'],
            'promised_date' => ['nullable', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        return response()->json(['data' => $billing->adjustInvoice(
            $kosId,
            $invoiceId,
            $this->user($request),
            (string) $input['type'],
            isset($input['amount']) ? (int) $input['amount'] : null,
            isset($input['promised_date']) ? (string) $input['promised_date'] : null,
            (string) $input['reason'],
        )]);
    }

    public function adjustments(Request $request, int $kosId, BillingService $billing): JsonResponse
    {
        $input = $request->validate(['status' => ['nullable', 'in:pending,approved,rejected']]);

        return response()->json(['data' => $billing->adjustments(
            $kosId,
            $this->user($request),
            $input['status'] ?? null,
        )]);
    }

    public function decideAdjustment(
        Request $request,
        int $kosId,
        int $adjustmentId,
        BillingService $billing,
    ): SymfonyResponse {
        $input = $request->validate(['approve' => ['required', 'boolean']]);
        $billing->decideAdjustment(
            $kosId,
            $adjustmentId,
            $this->user($request),
            (bool) $input['approve'],
        );

        return response()->noContent();
    }

    public function requestAdjustment(Request $request, int $kosId, int $invoiceId, BillingService $billing, \App\Services\NotificationService $notifications): JsonResponse
    {
        $input = $request->validate([
            'type' => ['required', 'in:extend,reduce'],
            'amount' => ['nullable', 'integer', 'min:1'],
            'promised_date' => ['nullable', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $id = $billing->requestAdjustment($kosId, $invoiceId, $this->user($request), $input['type'],
            isset($input['amount']) ? (int) $input['amount'] : null, $input['promised_date'] ?? null, $input['reason'], $notifications);

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function myAdjustments(Request $request, int $kosId, BillingService $billing): JsonResponse
    {
        return response()->json(['data' => $billing->myAdjustments($kosId, $this->user($request))]);
    }

    public function myInvoices(Request $request, int $kosId, BillingService $billing): JsonResponse
    {
        return response()->json(['data' => $billing->invoices($kosId, $this->user($request))]);
    }

    public function myPayments(Request $request, int $kosId, BillingService $billing): JsonResponse
    {
        return response()->json(['data' => $billing->myPayments($kosId, $this->user($request))]);
    }

    public function submitTransfer(
        Request $request,
        int $kosId,
        int $invoiceId,
        BillingService $billing,
        NotificationService $notifications,
    ): JsonResponse {
        $input = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);
        $id = $billing->submitTransfer(
            $kosId,
            $invoiceId,
            $this->user($request),
            (int) $input['amount'],
            $input['proof'],
            $notifications,
        );

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function recordCash(Request $request, int $kosId, int $invoiceId, BillingService $billing): JsonResponse
    {
        $input = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:255'],
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ], ['proof.required' => 'Bukti pembayaran wajib diunggah.']);
        $id = $billing->recordCash(
            $kosId,
            $invoiceId,
            $this->user($request),
            (int) $input['amount'],
            $input['note'] ?? null,
            $input['proof'],
        );

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function payments(Request $request, int $kosId, BillingService $billing): JsonResponse
    {
        $input = $request->validate(['status' => ['nullable', 'in:pending,confirmed,rejected']]);

        return response()->json(['data' => $billing->payments(
            $kosId,
            $this->user($request),
            $input['status'] ?? null,
        )]);
    }

    public function confirmPayment(Request $request, int $kosId, int $paymentId, BillingService $billing): SymfonyResponse
    {
        return $this->decidePayment($request, $kosId, $paymentId, $billing, true);
    }

    public function rejectPayment(Request $request, int $kosId, int $paymentId, BillingService $billing): SymfonyResponse
    {
        return $this->decidePayment($request, $kosId, $paymentId, $billing, false);
    }

    public function proof(Request $request, int $kosId, int $paymentId, BillingService $billing): SymfonyResponse
    {
        $proof = $billing->proof($kosId, $paymentId, $this->user($request));
        $fileName = basename($proof['path']);

        $response = response()->file(Storage::disk('local')->path($proof['path']));
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Content-Type', $proof['mime']);
        $response->headers->set('Content-Disposition', 'inline; filename="'.$fileName.'"');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    private function decidePayment(
        Request $request,
        int $kosId,
        int $paymentId,
        BillingService $billing,
        bool $confirm,
    ): SymfonyResponse {
        $input = $request->validate(['note' => ['nullable', 'string', 'max:255']]);
        $billing->decidePayment(
            $kosId,
            $paymentId,
            $this->user($request),
            $confirm,
            $input['note'] ?? null,
        );

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
