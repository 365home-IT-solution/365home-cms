<?php

namespace Modules\Payment\App\Filament\Resources\OrderResource\Pages;

use Filament\Actions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Illuminate\Support\Carbon;
use Modules\Category\Entities\Category;
use Modules\Payment\App\Services\CustomerBookingReport;
use Filament\Resources\Pages\ListRecords;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Payment\App\Exports\OrdersExport;
use Modules\Payment\App\Exports\CustomerOrderCountExport;
use Modules\Payment\App\Filament\Resources\OrderResource;

class ListOrder extends ListRecords
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->visible(fn () => auth()->user()?->can('create_order') ?? false),

            // ACTION: XUẤT EXCEL
            Actions\Action::make('export')
                ->label('Xuất Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->requiresConfirmation()
                ->color('success')
                ->form([
                  DateTimePicker::make('date_from')
                    ->label('Từ ngày')
                    ->native(false)
                            ->seconds(false)
                            ->timezone('Asia/Ho_Chi_Minh')
                            ->displayFormat('d/m/Y H:i'),
                DateTimePicker::make('date_to')
                    ->label('Đến ngày')
                    ->native(false)
                            ->seconds(false)
                            ->timezone('Asia/Ho_Chi_Minh')
                            ->displayFormat('d/m/Y H:i'),
                    Select::make('status')->label('Trạng thái')->options(['pending' => 'Đang chờ','paid' => 'Đã thanh toán','deposit' => 'Đã đặt cọc','failed' => 'Thất bại','cancelled_payment' => 'Hủy QR','refunded' => 'Hoàn tiền']),
                    Select::make('payment_method')->label('Phương thức thanh toán')->options(['PayOS' => 'PayOS','cod' => 'Tiền mặt']),
                ])
                ->action(function (array $data) {
                    $user             = auth()->user();
                    $allowedBranchIds = ($user && ! $user->isSuperAdmin()) ? $user->allowedBranchIds() : null;

                    $fileName = 'orders_' . now()->format('Y-m-d_His') . '.xlsx';
                    return Excel::download(new OrdersExport($data, null, $allowedBranchIds), $fileName);
                }),

            // ACTION: BÁO CÁO KHÁCH ĐẶT PHÒNG (PDF) — tổng đơn, khách mới, khách cũ, tần suất khách cũ theo tháng + biểu đồ,
            // nhận định, đề xuất (Modules\Payment\App\Services\CustomerBookingReport). Super admin chọn đối tác; tài khoản
            // khác luôn bị khoá theo đối tác + chi nhánh được phân quyền của mình.
            Actions\Action::make('customer_report')
                ->label('Báo cáo khách')
                ->icon('heroicon-o-chart-bar')
                ->color('gray')
                ->modalHeading('Báo cáo khách đặt phòng (PDF)')
                ->modalDescription('Tổng đơn, khách mới, khách cũ và tần suất đặt của khách cũ theo từng tháng, kèm biểu đồ và nhận định. Chỉ tính đơn thành công (đã thanh toán, đã cọc, hoàn tất).')
                ->modalSubmitActionLabel('Xuất PDF')
                ->modalWidth('lg')
                ->form([
                    Select::make('partner_id')
                        ->label('Đối tác')
                        ->placeholder('Tất cả đối tác')
                        ->options(fn () => \App\Support\ActivePartner::options())
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('branch_ids', []))
                        ->default(fn () => ($u = auth()->user()) && ! $u->seesAllPartners() ? $u->partner_id : null)
                        ->visible(fn () => auth()->user()?->isSuperAdmin() ?? false),
                    Select::make('branch_ids')
                        ->label('Chi nhánh')
                        ->placeholder('Tất cả chi nhánh')
                        ->multiple()
                        ->searchable()
                        ->options(fn (Get $get) => static::reportBranchOptions($get('partner_id'))),
                    DatePicker::make('date_from')
                        ->label('Từ ngày')
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->default(fn () => now()->startOfYear())
                        ->required(),
                    DatePicker::make('date_to')
                        ->label('Đến ngày')
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->default(fn () => now())
                        ->afterOrEqual('date_from')
                        ->required()
                        ->helperText('Tối đa ' . CustomerBookingReport::MAX_MONTHS . ' tháng.'),
                    Select::make('basis')
                        ->label('Tính tháng theo')
                        ->options(CustomerBookingReport::BASIS)
                        ->default('created')
                        ->selectablePlaceholder(false)
                        ->required(),
                ])
                ->action(function (array $data, Actions\Action $action) {
                    $user = auth()->user();
                    $from = Carbon::parse($data['date_from'])->startOfMonth();
                    $to = Carbon::parse($data['date_to'])->startOfMonth();

                    if ($from->diffInMonths($to) + 1 > CustomerBookingReport::MAX_MONTHS) {
                        Notification::make()
                            ->title('Khoảng thời gian quá dài')
                            ->body('Chọn tối đa ' . CustomerBookingReport::MAX_MONTHS . ' tháng cho mỗi báo cáo.')
                            ->warning()
                            ->send();
                        $action->halt();
                    }

                    // Tài khoản không phải super admin: luôn đúng đối tác của mình; "Tất cả chi nhánh" = các chi nhánh được
                    // phân quyền; chọn chi nhánh ngoài phạm vi thì bị bỏ qua.
                    $partnerId = $user->isSuperAdmin() ? ($data['partner_id'] ?? null) : $user->partner_id;
                    $branchIds = array_map('intval', (array) ($data['branch_ids'] ?? []));
                    if (! $user->isSuperAdmin()) {
                        $allowed = array_map('intval', array_keys(static::reportBranchOptions(null)));
                        $branchIds = $branchIds === [] ? $allowed : array_values(array_intersect($branchIds, $allowed));
                    }

                    $service = app(CustomerBookingReport::class);
                    $report = $service->build([
                        'partner_id' => $partnerId,
                        'branch_ids' => $branchIds,
                        'date_from'  => $data['date_from'],
                        'date_to'    => $data['date_to'],
                        'basis'      => $data['basis'] ?? 'created',
                    ], $user);
                    $pdf = $service->renderPdf($report);

                    $fileName = 'bao-cao-khach-' . Carbon::parse($data['date_from'])->format('Ymd') . '-' . Carbon::parse($data['date_to'])->format('Ymd') . '.pdf';

                    return response()->streamDownload(fn () => print ($pdf), $fileName, ['Content-Type' => 'application/pdf']);
                }),

            // ACTION: XUẤT DANH SÁCH KHÁCH HÀNG (GỘP THEO SỐ ĐIỆN THOẠI) - CHỈ SUPER ADMIN
            Actions\Action::make('export_customers')
                ->label('Xuất khách hàng')
                ->icon('heroicon-o-users')
                ->requiresConfirmation()
                ->color('info')
                ->visible(fn () => auth()->user()?->isSuperAdmin() ?? false)
                ->form([
                    DateTimePicker::make('date_from')
                        ->label('Từ ngày')
                        ->native(false)
                        ->seconds(false)
                        ->timezone('Asia/Ho_Chi_Minh')
                        ->displayFormat('d/m/Y H:i'),
                    DateTimePicker::make('date_to')
                        ->label('Đến ngày')
                        ->native(false)
                        ->seconds(false)
                        ->timezone('Asia/Ho_Chi_Minh')
                        ->displayFormat('d/m/Y H:i'),
                    Select::make('status')->label('Trạng thái')->options(['pending' => 'Đang chờ','paid' => 'Đã thanh toán','deposit' => 'Đã đặt cọc','failed' => 'Thất bại','cancelled_payment' => 'Hủy QR','refunded' => 'Hoàn tiền']),
                    Select::make('account_status')
                        ->label('Loại khách hàng')
                        ->placeholder('Tất cả')
                        ->options([
                            'has_account' => 'Khách đã có tài khoản',
                            'no_account'  => 'Khách không có tài khoản',
                        ]),
                ])
                ->action(function (array $data) {
                    $fileName = 'khach_hang_' . now()->format('Y-m-d_His') . '.xlsx';
                    return Excel::download(new CustomerOrderCountExport($data), $fileName);
                }),
        ];
    }

    // Chi nhánh chọn được trong "Báo cáo khách": super admin — chi nhánh của đối tác đã chọn (chưa chọn = mọi chi nhánh);
    // tài khoản khác — chi nhánh của đối tác mình, thu hẹp theo chi nhánh được phân quyền.
    protected static function reportBranchOptions(?string $partnerId): array
    {
        $user = auth()->user();
        $query = Category::withoutGlobalScopes()->where('category_type', 'product')->whereNull('parent_id');

        if ($user?->isSuperAdmin()) {
            $pid = $partnerId ?: ($user->seesAllPartners() ? null : $user->partner_id);
            $query->when($pid, fn ($q) => $q->where('partner_id', $pid));
        } else {
            $query->where('partner_id', $user?->partner_id);
            $allowed = $user?->rootProductCategoryIds() ?? [];
            if ($allowed !== []) {
                $query->whereIn('id', $allowed);
            }
        }

        return $query->orderBy('name')->pluck('name', 'id')->all();
    }
}
