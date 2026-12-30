<?php

declare(strict_types=1);

namespace Modules\Payment\App\Services;

use App\Models\Partner;
use App\Models\User;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Carbon;
use Modules\Category\Entities\Category;
use Modules\Payment\Entities\Order;
use Modules\Payment\Entities\OrderItem;

/**
 * Báo cáo khách đặt phòng theo tháng (nút "Báo cáo khách" ở trang Đơn hàng — ListOrder): tổng đơn, khách mới, khách cũ,
 * đơn của từng nhóm, tần suất đặt của khách cũ, tỷ lệ khách cũ + nhận định / đề xuất tự sinh từ số liệu → PDF.
 *
 * Định nghĩa (giống câu SQL phân tích đã thống nhất):
 *  - Đơn thành công: status paid / deposit / completed, không exclude_from_stats (+ đối tác bật "Tính vào thống kê hệ
 *    thống" khi xem tất cả đối tác — Order::countedInStats()).
 *  - Khách: số điện thoại người đặt đã chuẩn hoá (chỉ giữ số, 84xxxxxxxxx → 0xxxxxxxxx); không có SĐT → tài khoản khách.
 *  - Khách mới của tháng: đơn thành công ĐẦU TIÊN từ trước tới giờ (trong cùng phạm vi đối tác / chi nhánh) rơi vào tháng
 *    đó. Khách cũ: đặt trong tháng và đã có đơn thành công trước tháng đó.
 *  - Tháng: theo ngày khách đặt (created_at) hoặc ngày nhận phòng (khung đầu tiên của đơn) — tuỳ chọn.
 */
class CustomerBookingReport
{
    public const STATUSES = ['paid', 'deposit', 'completed'];
    public const MAX_MONTHS = 24;
    public const BASIS = ['created' => 'Ngày khách đặt', 'checkin' => 'Ngày nhận phòng'];

    /**
     * @param  array{partner_id?: ?string, branch_ids?: array<int>, date_from: string, date_to: string, basis?: string}  $filters
     */
    public function build(array $filters, User $viewer): array
    {
        $from = Carbon::parse($filters['date_from'])->startOfDay();
        $to = Carbon::parse($filters['date_to'])->endOfDay();
        $basis = array_key_exists($filters['basis'] ?? '', self::BASIS) ? $filters['basis'] : 'created';
        $partnerId = $filters['partner_id'] ?? null;
        $branchIds = array_values(array_filter(array_map('intval', (array) ($filters['branch_ids'] ?? []))));

        // ── Đơn thành công trong phạm vi (cả lịch sử, để biết lần đặt đầu tiên của từng khách) ──
        $orders = (new Order())->getTable();
        $query = Order::withoutGlobalScopes()
            ->countedInStats($viewer)
            ->whereIn($orders . '.status', self::STATUSES)
            ->when($partnerId, fn ($q) => $q->where($orders . '.partner_id', $partnerId))
            ->when($branchIds !== [], fn ($q) => $q->whereIn($orders . '.category_id', $branchIds))
            ->select([$orders . '.id', $orders . '.created_at', $orders . '.buyer_phone', $orders . '.customer_id']);

        if ($basis === 'checkin') {
            $query->addSelect(['first_checkin' => OrderItem::query()
                ->selectRaw('MIN(checkin_date)')
                ->whereColumn('order_id', $orders . '.id')
                ->where('extra_fee', 0)]);
        } else {
            $query->where($orders . '.created_at', '<=', $to);
        }

        $events = [];        // [ [key, at(Carbon)] ]
        $firstAt = [];       // key => timestamp lần đặt đầu tiên
        $dataStart = null;

        foreach ($query->toBase()->cursor() as $row) {
            $at = $basis === 'checkin' && ! empty($row->first_checkin)
                ? Carbon::parse($row->first_checkin)
                : Carbon::parse($row->created_at);

            if ($at->greaterThan($to)) {
                continue;
            }

            $key = self::customerKey($row->buyer_phone, $row->customer_id, (int) $row->id);
            $ts = $at->getTimestamp();
            $firstAt[$key] = isset($firstAt[$key]) ? min($firstAt[$key], $ts) : $ts;
            $dataStart = $dataStart === null ? $ts : min($dataStart, $ts);

            if ($at->greaterThanOrEqualTo($from)) {
                $events[] = [$key, $at->format('Y-m')];
            }
        }

        // ── Gom theo tháng ──
        $months = [];
        for ($m = $from->copy()->startOfMonth(); $m->lessThanOrEqualTo($to); $m->addMonth()) {
            $months[$m->format('Y-m')] = ['orders' => 0, 'new_orders' => 0, 'old_orders' => 0, 'new' => [], 'old' => []];
        }

        foreach ($events as [$key, $ym]) {
            if (! isset($months[$ym])) {
                continue;
            }
            $firstYm = date('Y-m', $firstAt[$key]);
            $isNew = $firstYm === $ym;
            $months[$ym]['orders']++;
            $months[$ym][$isNew ? 'new_orders' : 'old_orders']++;
            $months[$ym][$isNew ? 'new' : 'old'][$key] = true;
        }

        $rows = [];
        foreach ($months as $ym => $m) {
            $new = count($m['new']);
            $old = count($m['old']);
            $customers = $new + $old;
            $rows[] = [
                'ym'         => $ym,
                'label'      => 'T' . (int) substr($ym, 5) . (count($months) > 12 || $from->year !== $to->year ? '/' . substr($ym, 2, 2) : ''),
                'orders'     => $m['orders'],
                'customers'  => $customers,
                'new'        => $new,
                'old'        => $old,
                'new_orders' => $m['new_orders'],
                'old_orders' => $m['old_orders'],
                'freq_old'   => $old > 0 ? round($m['old_orders'] / $old, 2) : null,
                'old_share'  => $customers > 0 ? round(100 * $old / $customers, 1) : null,
            ];
        }

        $totals = [
            'orders'           => array_sum(array_column($rows, 'orders')),
            'new'              => array_sum(array_column($rows, 'new')),
            'new_orders'       => array_sum(array_column($rows, 'new_orders')),
            'old_orders'       => array_sum(array_column($rows, 'old_orders')),
            'old_months'       => array_sum(array_column($rows, 'old')),
            'unique_customers' => count(array_unique(array_column($events, 0))),
        ];
        $totals['freq_old'] = $totals['old_months'] > 0 ? round($totals['old_orders'] / $totals['old_months'], 2) : null;
        $totals['avg_orders'] = count($rows) ? round($totals['orders'] / count($rows), 1) : 0;

        $lastMonthEnd = $to->copy()->endOfMonth()->startOfDay();
        $partialLast = $to->copy()->startOfDay()->lessThan($lastMonthEnd);
        $partialFirst = $from->day !== 1;

        $report = [
            'filters' => [
                'from'         => $from,
                'to'           => $to,
                'basis'        => $basis,
                'basis_label'  => self::BASIS[$basis],
                'partner_name' => $partnerId ? (Partner::query()->whereKey($partnerId)->value('name') ?? 'Đối tác') : 'Tất cả đối tác',
                'branch_names' => $branchIds !== []
                    ? Category::withoutGlobalScopes()->whereIn('id', $branchIds)->orderBy('name')->pluck('name')->all()
                    : [],
            ],
            'rows'          => $rows,
            'totals'        => $totals,
            'data_start'    => $dataStart ? Carbon::createFromTimestamp($dataStart) : null,
            'partial_first' => $partialFirst,
            'partial_last'  => $partialLast,
            'generated_at'  => now(),
            'generated_by'  => $viewer->fullname ?: $viewer->email,
        ];
        $report['insights'] = $this->insights($report);
        $report['recommendations'] = $this->recommendations($report);
        $report['notes'] = $this->notes($report);

        return $report;
    }

    public function renderPdf(array $report): string
    {
        $html = view('payment::pdf.customer-booking-report', ['r' => $report])->render();

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans'); // tiếng Việt có dấu

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml('<meta charset="utf-8">' . $html);
        $dompdf->setPaper('A4');
        $dompdf->render();

        return $dompdf->output();
    }

    public static function customerKey(?string $phone, $customerId, int $orderId): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (strlen($digits) === 11 && str_starts_with($digits, '84')) {
            $digits = '0' . substr($digits, 2);
        }

        if ($digits !== '') {
            return 'p:' . $digits;
        }

        return $customerId ? 'c:' . $customerId : 'o:' . $orderId;
    }

    // ── Nhận định / đề xuất / lưu ý — câu chữ sinh từ số liệu, không phán đoán ngoài dữ liệu ──

    private function insights(array $r): array
    {
        $rows = $r['rows'];
        $n = count($rows);
        $t = $r['totals'];
        $out = [];

        if ($t['orders'] === 0) {
            return ['Không có đơn thành công nào trong khoảng thời gian và phạm vi đã chọn.'];
        }

        $out[] = sprintf('Có %s đơn thành công từ %s khách khác nhau, trung bình %s đơn mỗi tháng.',
            self::num($t['orders']), self::num($t['unique_customers']), self::dec($t['avg_orders'], 1));

        if ($n >= 4) {
            $half = intdiv($n, 2);
            $a = array_sum(array_column(array_slice($rows, 0, $half), 'orders')) / $half;
            $b = array_sum(array_column(array_slice($rows, $n - $half), 'orders')) / $half;
            if ($a > 0) {
                $out[] = sprintf('Trung bình %d tháng cuối là %s đơn/tháng, %s %s%% so với %d tháng đầu (%s đơn/tháng).',
                    $half, self::dec($b, 0), $b >= $a ? 'cao hơn' : 'thấp hơn', self::dec(abs($b / $a - 1) * 100, 0), $half, self::dec($a, 0));
            }

            $third = max(1, intdiv($n, 3));
            $newA = array_sum(array_column(array_slice($rows, 0, $third), 'new')) / $third;
            $newB = array_sum(array_column(array_slice($rows, $n - $third), 'new')) / $third;
            if ($newA > 0) {
                $out[] = sprintf('Khách mới: trung bình %s người/tháng ở %d tháng đầu, %s người/tháng ở %d tháng cuối (%s%s%%).',
                    self::dec($newA, 0), $third, self::dec($newB, 0), $third, $newB >= $newA ? '+' : '−', self::dec(abs($newB / $newA - 1) * 100, 0));
            }
        }

        $first = $rows[0];
        $last = $rows[$n - 1];
        if ($first['old_share'] !== null && $last['old_share'] !== null && $n >= 2) {
            $out[] = sprintf('Tỷ lệ khách cũ trên tổng số khách đi từ %s%% (%s) tới %s%% (%s).',
                self::dec($first['old_share'], 1), $first['label'], self::dec($last['old_share'], 1), $last['label']);
        }

        foreach ($rows as $i => $row) {
            if ($i > 0 && $row['old'] > $row['new'] && $rows[$i - 1]['old'] <= $rows[$i - 1]['new']) {
                $out[] = sprintf('Từ %s, số khách cũ đặt phòng nhiều hơn số khách mới.', $row['label']);
                break;
            }
        }

        if ($last['orders'] > 0) {
            $out[] = sprintf('Tháng cuối (%s): %s/%s đơn (%s%%) đến từ khách cũ.',
                $last['label'], self::num($last['old_orders']), self::num($last['orders']), self::dec(100 * $last['old_orders'] / $last['orders'], 0));
        }

        if ($t['freq_old'] !== null) {
            $freqs = array_filter(array_column($rows, 'freq_old'), fn ($v) => $v !== null);
            $out[] = sprintf('Mỗi khách cũ đặt trung bình %s lần mỗi tháng (dao động %s–%s).',
                self::dec($t['freq_old']), self::dec(min($freqs)), self::dec(max($freqs)));
        }

        $maxNew = array_reduce($rows, fn ($c, $x) => $c === null || $x['new'] > $c['new'] ? $x : $c);
        $minNew = array_reduce($rows, fn ($c, $x) => $c === null || $x['new'] < $c['new'] ? $x : $c);
        if ($n >= 3) {
            $out[] = sprintf('Khách mới nhiều nhất ở %s (%s người), ít nhất ở %s (%s người).',
                $maxNew['label'], self::num($maxNew['new']), $minNew['label'], self::num($minNew['new']));
        }

        return $out;
    }

    private function recommendations(array $r): array
    {
        $rows = $r['rows'];
        $n = count($rows);
        $out = [];

        if ($r['totals']['orders'] === 0) {
            return [];
        }

        $third = max(1, intdiv($n, 3));
        $newA = array_sum(array_column(array_slice($rows, 0, $third), 'new')) / $third;
        $newB = array_sum(array_column(array_slice($rows, $n - $third), 'new')) / $third;
        $lastShare = (float) ($rows[$n - 1]['old_share'] ?? 0);

        if ($n >= 4 && $newA > 0 && $newB < $newA * 0.9) {
            $out[] = '<b>Ưu tiên kéo khách mới:</b> số khách mới đang giảm. Đẩy SEO, trang Ưu đãi và ưu đãi đơn đầu tiên; đặt mục tiêu khách mới mỗi tháng và theo dõi bằng báo cáo này.';
        } else {
            $out[] = '<b>Giữ đà khách mới:</b> đặt mục tiêu số khách mới mỗi tháng và theo dõi bằng báo cáo này.';
        }

        if ($lastShare >= 50) {
            $out[] = '<b>Biến khách cũ thành kênh kéo khách mới:</b> khách cũ chiếm từ một nửa số khách, chương trình giới thiệu bạn bè sẽ hiệu quả.';
            $out[] = '<b>Giữ chân khách cũ:</b> tích điểm hoặc ưu đãi từ lần đặt thứ 3 — nhóm này đang mang lại phần lớn số đơn.';
        } else {
            $out[] = '<b>Tăng tỷ lệ quay lại:</b> gửi ưu đãi lần đặt tiếp theo sau khi khách trả phòng, nhắc lại qua Zalo / SMS.';
        }

        if ($r['filters']['branch_names'] === []) {
            $out[] = '<b>Phân tích tiếp theo chi nhánh:</b> xuất lại báo cáo cho từng chi nhánh để biết chi nhánh nào đang tăng / giảm.';
        }

        return $out;
    }

    private function notes(array $r): array
    {
        $out = [];
        $from = $r['filters']['from'];

        if ($r['data_start'] && $r['data_start']->lessThan($from->copy()->addMonths(2)) && $r['data_start']->greaterThan($from->copy()->subMonths(2))) {
            $out[] = sprintf('<b>Dữ liệu bắt đầu từ %s:</b> các tháng đầu chưa có lịch sử để nhận ra khách quen, nên số khách mới cao hơn thực tế; nên so sánh từ tháng thứ 3.',
                $r['data_start']->format('d/m/Y'));
        }
        if ($r['partial_first']) {
            $out[] = sprintf('<b>Tháng đầu chưa đủ tháng:</b> tính từ %s.', $from->format('d/m/Y'));
        }
        if ($r['partial_last']) {
            $out[] = sprintf('<b>Tháng cuối chưa đủ tháng:</b> tính đến hết %s.', $r['filters']['to']->format('d/m/Y'));
        }
        $out[] = '<b>Nhận diện khách bằng số điện thoại:</b> một người đặt hộ nhiều người bằng cùng số được tính là một khách, nên số khách cũ có thể cao hơn thực tế một chút.';
        if ($r['filters']['branch_names'] !== []) {
            $out[] = '<b>Khách mới / khách cũ tính trong phạm vi chi nhánh đã chọn:</b> khách đã từng đặt ở chi nhánh khác vẫn là khách mới của chi nhánh này.';
        }

        return $out;
    }

    public static function num($v): string
    {
        return number_format((float) $v, 0, ',', '.');
    }

    public static function dec($v, int $d = 2): string
    {
        return number_format((float) $v, $d, ',', '.');
    }
}
