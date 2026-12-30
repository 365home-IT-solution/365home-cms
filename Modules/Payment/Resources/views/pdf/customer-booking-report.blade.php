@php
    use Modules\Payment\App\Services\CustomerBookingReport as R;

    $rows = $r['rows'];
    $t = $r['totals'];
    $f = $r['filters'];
    $count = max(1, count($rows));
    $last = $rows[count($rows) - 1] ?? null;

    // Biểu đồ dựng bằng HTML (dompdf vẽ chữ tiếng Việt chuẩn, không cần GD / font hệ thống).
    $plotH = 140;
    $maxOrders = max(1, max(array_column($rows, 'orders') ?: [0]));
    $maxCust = max(1, max(array_merge(array_column($rows, 'new'), array_column($rows, 'old')) ?: [0]));
    $px = fn ($v, $max) => (int) round($v / $max * $plotH);
    $barW = $count > 18 ? 12 : ($count > 12 ? 16 : 26);
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
<style>
    @page { margin: 54px 60px 60px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #191919; line-height: 1.5; }
    h1 { font-size: 19px; margin: 0 0 4px; }
    h2 { font-size: 13px; margin: 18px 0 6px; }
    h3 { font-size: 11px; margin: 10px 0 3px; }
    .sub { color: #666; font-size: 9px; margin: 0 0 12px; }
    .muted { color: #666; }
    .cap { color: #666; font-size: 8.5px; margin: 4px 0 8px; }
    p { margin: 0 0 6px; }
    ul { margin: 0 0 6px 0; padding-left: 14px; }
    li { margin: 0 0 3px; }

    table.kpi { width: 100%; border-collapse: collapse; background: #f5f6f8; border: 1px solid #e2e2e2; margin-bottom: 12px; }
    table.kpi td { width: 25%; text-align: center; padding: 10px 6px; border-left: 1px solid #e2e2e2; }
    table.kpi td:first-child { border-left: 0; }
    .kpi-v { font-size: 17px; font-weight: bold; }
    .kpi-l { font-size: 8px; color: #666; }

    .legend { font-size: 8.5px; margin: 0 0 4px; }
    .sw { display: inline-block; width: 9px; height: 9px; margin: 0 4px -1px 10px; }
    .sw:first-child { margin-left: 0; }

    table.chart { width: 100%; border-collapse: collapse; table-layout: fixed; }
    table.chart td.col { vertical-align: bottom; text-align: center; height: {{ $plotH + 18 }}px; border-bottom: 1px solid #c9c9c9; padding: 0 1px; }
    table.chart td.lbl { text-align: center; font-size: 8px; color: #666; padding-top: 3px; }
    .bar { margin: 0 auto; }
    .val { font-size: 7.5px; color: #191919; }
    table.pair { border-collapse: collapse; margin: 0 auto; }
    table.pair td { vertical-align: bottom; padding: 0 1px; }

    table.data { width: 100%; border-collapse: collapse; font-size: 8.5px; }
    table.data th { border-bottom: 1.2px solid #191919; padding: 4px 4px; font-size: 7.8px; text-align: center; vertical-align: bottom; }
    table.data td { border-bottom: 0.5px solid #e2e2e2; padding: 3.5px 4px; text-align: right; }
    table.data td:first-child { text-align: left; }
    table.data tr.total td { border-top: 1.2px solid #191919; border-bottom: 0; background: #f5f6f8; font-weight: bold; }

    .blue { background: #257de0; }
    .orange { background: #f47230; }
    .page-break { page-break-before: always; }
    .footer { position: fixed; bottom: -34px; left: 0; right: 0; font-size: 7.5px; color: #666; }
</style>
</head>
<body>
<div class="footer">365home — Báo cáo khách đặt phòng · Lập {{ $r['generated_at']->format('d/m/Y H:i') }} bởi {{ $r['generated_by'] }}</div>

<h1>Báo cáo khách đặt phòng</h1>
<p class="sub">
    {{ $f['partner_name'] }} · {{ $f['branch_names'] ? implode(', ', $f['branch_names']) : 'Tất cả chi nhánh' }}<br>
    Từ {{ $f['from']->format('d/m/Y') }} đến {{ $f['to']->format('d/m/Y') }} · Tháng tính theo {{ mb_strtolower($f['basis_label']) }} ·
    Chỉ tính đơn thành công (đã thanh toán, đã cọc, hoàn tất)
</p>

<table class="kpi"><tr>
    <td><div class="kpi-v">{{ R::num($t['orders']) }}</div><div class="kpi-l">đơn thành công</div></td>
    <td><div class="kpi-v">{{ R::num($t['new']) }}</div><div class="kpi-l">khách mới</div></td>
    <td><div class="kpi-v">{{ $last && $last['old_share'] !== null ? R::dec($last['old_share'], 1) . '%' : '—' }}</div><div class="kpi-l">tỷ lệ khách cũ {{ $last['label'] ?? '' }}</div></td>
    <td><div class="kpi-v">{{ $t['freq_old'] !== null ? R::dec($t['freq_old']) : '—' }}</div><div class="kpi-l">đơn / khách cũ / tháng</div></td>
</tr></table>

@if ($r['insights'])
    <p><b>Tóm tắt:</b> {{ $r['insights'][0] }}</p>
@endif

<h2>1. Số đơn mỗi tháng, chia theo khách mới và khách cũ</h2>
<div class="legend"><span class="sw blue"></span>Đơn của khách mới <span class="sw orange"></span>Đơn của khách cũ</div>
<table class="chart">
    <tr>
        @foreach ($rows as $row)
            <td class="col">
                <div class="val">{{ $row['orders'] ?: '' }}</div>
                @if ($row['old_orders'] > 0)<div class="bar orange" style="width: {{ $barW }}px; height: {{ max(1, $px($row['old_orders'], $maxOrders)) }}px;"></div>@endif
                @if ($row['new_orders'] > 0)<div class="bar blue" style="width: {{ $barW }}px; height: {{ max(1, $px($row['new_orders'], $maxOrders)) }}px; border-top: 1px solid #fff;"></div>@endif
            </td>
        @endforeach
    </tr>
    <tr>@foreach ($rows as $row)<td class="lbl">{{ $row['label'] }}</td>@endforeach</tr>
</table>

<h2>2. Số khách mới và khách cũ mỗi tháng</h2>
<div class="legend"><span class="sw blue"></span>Khách mới <span class="sw orange"></span>Khách cũ</div>
<table class="chart">
    <tr>
        @foreach ($rows as $row)
            <td class="col">
                <table class="pair"><tr>
                    <td><div class="val">{{ $row['new'] ?: '' }}</div>@if ($row['new'] > 0)<div class="bar blue" style="width: {{ (int) ($barW / 2) }}px; height: {{ max(1, $px($row['new'], $maxCust)) }}px;"></div>@endif</td>
                    <td><div class="val">{{ $row['old'] ?: '' }}</div>@if ($row['old'] > 0)<div class="bar orange" style="width: {{ (int) ($barW / 2) }}px; height: {{ max(1, $px($row['old'], $maxCust)) }}px;"></div>@endif</td>
                </tr></table>
            </td>
        @endforeach
    </tr>
    <tr>@foreach ($rows as $row)<td class="lbl">{{ $row['label'] }}</td>@endforeach</tr>
</table>

<h2>3. Tỷ lệ khách cũ trên tổng số khách của tháng</h2>
<table class="chart">
    <tr>
        @foreach ($rows as $row)
            <td class="col">
                <div class="val">{{ $row['old_share'] !== null ? R::dec($row['old_share'], 0) . '%' : '' }}</div>
                @if (($row['old_share'] ?? 0) > 0)<div class="bar orange" style="width: {{ $barW }}px; height: {{ max(1, $px($row['old_share'], 100)) }}px;"></div>@endif
            </td>
        @endforeach
    </tr>
    <tr>@foreach ($rows as $row)<td class="lbl">{{ $row['label'] }}</td>@endforeach</tr>
</table>
<p class="cap">Cột cao 100% = toàn bộ khách của tháng là khách cũ.</p>

<div class="page-break"></div>
<h2>4. Bảng thống kê theo tháng</h2>
<table class="data">
    <tr>
        <th>Tháng</th><th>Tổng đơn</th><th>Tổng khách</th><th>Khách mới</th><th>Khách cũ</th>
        <th>Đơn của khách mới</th><th>Đơn của khách cũ</th><th>Tần suất khách cũ</th><th>Tỷ lệ khách cũ</th>
    </tr>
    @foreach ($rows as $row)
        <tr>
            <td>{{ $row['label'] }}</td>
            <td>{{ R::num($row['orders']) }}</td>
            <td>{{ R::num($row['customers']) }}</td>
            <td>{{ R::num($row['new']) }}</td>
            <td>{{ R::num($row['old']) }}</td>
            <td>{{ R::num($row['new_orders']) }}</td>
            <td>{{ R::num($row['old_orders']) }}</td>
            <td>{{ $row['freq_old'] !== null ? R::dec($row['freq_old']) : '—' }}</td>
            <td>{{ $row['old_share'] !== null ? R::dec($row['old_share'], 1) . '%' : '—' }}</td>
        </tr>
    @endforeach
    <tr class="total">
        <td>Cả kỳ</td>
        <td>{{ R::num($t['orders']) }}</td>
        <td>{{ R::num($t['unique_customers']) }}</td>
        <td>{{ R::num($t['new']) }}</td>
        <td>—</td>
        <td>{{ R::num($t['new_orders']) }}</td>
        <td>{{ R::num($t['old_orders']) }}</td>
        <td>{{ $t['freq_old'] !== null ? R::dec($t['freq_old']) : '—' }}</td>
        <td>—</td>
    </tr>
</table>
<p class="cap">Dòng Cả kỳ: Tổng khách là số khách khác nhau trong cả kỳ; Khách cũ không cộng qua các tháng (một khách đặt nhiều tháng bị đếm nhiều lần). Tần suất cả kỳ = đơn của khách cũ ÷ tổng lượt khách cũ theo tháng.</p>

<h2>5. Nhận định</h2>
<ul>@foreach ($r['insights'] as $line)<li>{{ $line }}</li>@endforeach</ul>

@if ($r['recommendations'])
    <h2>6. Đề xuất</h2>
    <ul>@foreach ($r['recommendations'] as $line)<li>{!! $line !!}</li>@endforeach</ul>
@endif

<h2>{{ $r['recommendations'] ? '7' : '6' }}. Lưu ý khi đọc số liệu</h2>
<ul>@foreach ($r['notes'] as $line)<li>{!! $line !!}</li>@endforeach</ul>

<h3>Định nghĩa</h3>
<ul>
    <li><b>Đơn thành công:</b> trạng thái đã thanh toán, đã cọc, hoàn tất; không gồm đơn chờ, huỷ, hoàn tiền và đơn đánh dấu không tính thống kê.</li>
    <li><b>Khách:</b> nhận diện bằng số điện thoại người đặt đã chuẩn hoá; đơn không có số điện thoại thì dùng tài khoản khách.</li>
    <li><b>Khách mới của tháng:</b> đơn thành công đầu tiên từ trước tới giờ của khách rơi vào tháng đó. <b>Khách cũ:</b> đặt trong tháng và đã có đơn thành công trước tháng đó.</li>
    <li><b>Tần suất khách cũ:</b> số đơn của khách cũ ÷ số khách cũ trong tháng.</li>
</ul>
</body>
</html>
