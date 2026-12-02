<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Payment\Entities\Order;
use Modules\Payment\Entities\PartnerSePayAccount;
use Modules\Payment\Entities\SePayPaymentLink;
use Modules\Payment\Entities\SePayTransaction;
use App\Services\Payment\SePayService;

// Nhật ký giao dịch SePay / Pay2S qua API — cùng dữ liệu, bộ lọc và nhãn trạng thái với CMS → "Giao dịch SePay / Pay2S" (chỉ đọc, chỉ Super Admin).
// Giao dịch "rejected" là tiền ĐÃ VÀO tài khoản đối tác nhưng đơn chưa được xác nhận (sai số tiền, chuyển trùng, đơn hết hạn...) — cần đối soát / hoàn tiền thủ công.
class SePayTransactionController extends Controller
{
    private const STATUS = [
        'processed' => 'Đã xác nhận đơn',
        'rejected' => 'Bị từ chối',
        'failed' => 'Lỗi xử lý (cổng sẽ gửi lại)',
        'received' => 'Đang xử lý',
    ];

    public function index(Request $request): JsonResponse
    {
        $this->authorizeSuperAdmin($request);
        $filters = $request->validate([
            'provider' => ['nullable', Rule::in(array_keys(PartnerSePayAccount::PROVIDERS))],
            'status' => ['nullable', Rule::in(array_keys(self::STATUS))],
            'partner_id' => ['nullable', 'string'],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = SePayTransaction::query()->with('account.partner')->orderByDesc('id');

        if (! empty($filters['provider'])) {
            $query->where('provider', $filters['provider']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['partner_id'])) {
            $query->whereHas('account', fn ($q) => $q->where('partner_id', $filters['partner_id']));
        }
        if (! empty($filters['q'])) {
            $like = '%' . $filters['q'] . '%';
            $query->where(fn ($q) => $q->where('payment_code', 'like', $like)->orWhere('reference_code', 'like', $like));
        }
        if (! empty($filters['from'])) {
            $query->where('transaction_at', '>=', $filters['from'] . ' 00:00:00');
        }
        if (! empty($filters['to'])) {
            $query->where('transaction_at', '<=', $filters['to'] . ' 23:59:59');
        }

        $page = $query->paginate((int) ($filters['per_page'] ?? 20));
        $orders = Order::withoutGlobalScopes()->whereIn('id', $page->getCollection()->pluck('order_id')->filter()->unique())->pluck('order_code', 'id');

        $page->getCollection()->transform(fn (SePayTransaction $tx) => $this->present($tx, $orders[$tx->order_id] ?? null));

        return response()->json($page);
    }

    public function show(Request $request, int $transaction): JsonResponse
    {
        $this->authorizeSuperAdmin($request);
        $tx = SePayTransaction::query()->with('account.partner')->findOrFail($transaction);
        $orderCode = $tx->order_id ? Order::withoutGlobalScopes()->where('id', $tx->order_id)->value('order_code') : null;

        // Dữ liệu gốc cổng gửi về (như nút "Chi tiết" ở CMS).
        return response()->json(['data' => $this->present($tx, $orderCode) + ['payload' => $tx->payload]]);
    }

    // GET /sepay-transactions/{id}/candidates — các yêu cầu thanh toán có thể gán cho giao dịch "Bị từ chối" chưa gắn đơn (khách ghi sai nội dung):
    // đang chờ, còn hạn, cùng tài khoản nhận và số tiền. Rỗng = không gán được (đơn đã hết hạn/huỷ thì xác nhận thủ công ở màn sửa đơn).
    public function candidates(Request $request, int $transaction): JsonResponse
    {
        $this->authorizeSuperAdmin($request);
        $tx = SePayTransaction::query()->with('account.partner')->findOrFail($transaction);

        return response()->json(['data' => app(SePayService::class)->assignableLinks($tx)->map(fn (SePayPaymentLink $link) => [
            'link_id' => $link->id,
            'payment_code' => $link->paymentCode(),
            'amount' => (int) $link->amount,
            'expires_at' => $link->expires_at?->toIso8601String(),
            'order_id' => $link->order_id,
            'order_code' => $link->order?->order_code !== null ? (string) $link->order->order_code : null,
            'buyer_name' => $link->order?->buyer_name,
        ])->values()]);
    }

    // POST /sepay-transactions/{id}/assign {link_id} — gán giao dịch vào yêu cầu thanh toán và xác nhận đơn (như khi tiền về đúng mã). Không hợp lệ → 422, giao dịch giữ nguyên.
    public function assign(Request $request, int $transaction): JsonResponse
    {
        $this->authorizeSuperAdmin($request);
        $input = $request->validate(['link_id' => ['required', 'integer']]);
        $tx = SePayTransaction::query()->with('account.partner')->findOrFail($transaction);
        $link = SePayPaymentLink::query()->findOrFail($input['link_id']);

        $result = app(SePayService::class)->assignTransaction($tx, $link, $request->user()?->email);

        if ($result['status'] !== 'processed') {
            return response()->json(['message' => $result['reason'] ?? 'Không gán được giao dịch.'], 422);
        }

        $tx = $tx->fresh()->load('account.partner');

        return response()->json(['message' => 'Đã gán giao dịch và xác nhận đơn.', 'data' => $this->present($tx, (string) $result['order']?->order_code)]);
    }

    private function present(SePayTransaction $tx, ?string $orderCode): array
    {
        return [
            'id' => $tx->id,
            'provider' => $tx->provider ?: PartnerSePayAccount::PROVIDER_SEPAY,
            'provider_transaction_id' => $tx->sepay_id,
            'partner' => $tx->account?->partner ? ['id' => $tx->account->partner->id, 'name' => $tx->account->partner->name] : null,
            'account_number' => $tx->account?->account_number,
            'order_id' => $tx->order_id,
            'order_code' => $orderCode !== null ? (string) $orderCode : null,
            'payment_code' => $tx->payment_code,
            'amount' => (int) $tx->amount,
            'reference_code' => $tx->reference_code,
            'transaction_at' => $tx->transaction_at?->toIso8601String(),
            'status' => $tx->status,
            'status_label' => self::STATUS[$tx->status] ?? $tx->status,
            'failure_reason' => $tx->failure_reason,
            // Cách khớp với đơn: null = theo mã trong nội dung; 'amount_time' = tự khớp theo số tiền + thời gian; 'manual' = admin gán tay.
            'match' => $tx->payload['match'] ?? null,
            'created_at' => $tx->created_at?->toIso8601String(),
        ];
    }

    private function authorizeSuperAdmin(Request $request): void
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Chỉ Super Admin được xem giao dịch SePay / Pay2S.');
    }
}
