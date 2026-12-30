<?php

namespace App\Http\Controllers;

use App\Services\QuoteApprovalService;
use App\Support\VietnameseMoney;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicQuoteController extends Controller
{
    public function show(string $token, QuoteApprovalService $quotes): View
    {
        try {
            $order = $quotes->findByToken($token);
        } catch (DomainException $e) {
            abort(response()->view('public.link-invalid', ['message' => $e->getMessage()], 404));
        }

        $order->loadMissing(['items', 'customer', 'vehicle']);

        return view('public.quote', [
            'order' => $order,
            'token' => $token,
            'garage' => config('garage'),
            'fingerprint' => $quotes->fingerprint($order),
            'split' => $order->isInsuranceClaim() ? $order->paymentSplit() : null,
            'money' => fn (mixed $v): string => VietnameseMoney::format($v),
        ]);
    }

    public function approve(string $token, Request $request, QuoteApprovalService $quotes): RedirectResponse
    {
        try {
            $order = $quotes->approveByCustomer($token, is_string($request->input('seen')) ? $request->input('seen') : null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('public.quote.show', $token)
            ->with('success', 'Đã duyệt báo giá '.$order->code.'. Gara sẽ tiến hành sửa chữa.');
    }

    public function reject(string $token, Request $request, QuoteApprovalService $quotes): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
            'seen' => ['nullable', 'string'],
        ], ['reason.max' => 'Lý do không được dài quá :max ký tự.']);

        try {
            $quotes->rejectByCustomer($token, $data['reason'] ?? null, $data['seen'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('public.quote.show', $token)
            ->with('success', 'Đã từ chối báo giá. Cảm ơn quý khách đã phản hồi.');
    }
}
