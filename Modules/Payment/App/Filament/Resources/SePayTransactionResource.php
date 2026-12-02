<?php

namespace Modules\Payment\App\Filament\Resources;

use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Modules\Payment\App\Filament\Resources\SePayTransactionResource\Pages;
use Modules\Payment\Entities\SePayTransaction;

// "Giao dịch SePay / Pay2S" — nhật ký MỌI giao dịch tiền vào mà SePay hoặc Pay2S báo về, chỉ super_admin. Dùng để đối soát: giao dịch "Bị từ chối"
// (sai số tiền, chuyển trùng, đơn đã hết hạn, nội dung không có mã...) là tiền ĐÃ VÀO tài khoản đối tác nhưng đơn chưa được xác nhận — cần xử lý thủ công/hoàn tiền.
// Riêng khách ghi sai nội dung (không có mã): nút "Gán vào đơn" chọn yêu cầu đang chờ cùng số tiền để xác nhận đơn.
class SePayTransactionResource extends Resource
{
    protected static ?string $model = SePayTransaction::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationLabel = 'Giao dịch SePay / Pay2S';

    protected static ?string $modelLabel = 'giao dịch SePay / Pay2S';

    protected static ?string $pluralModelLabel = 'Giao dịch SePay / Pay2S';

    public const STATUS = [
        'processed' => 'Đã xác nhận đơn',
        'rejected' => 'Bị từ chối',
        'failed' => 'Lỗi xử lý (cổng sẽ gửi lại)',
        'received' => 'Đang xử lý',
    ];

    public static function getNavigationGroup(): ?string
    {
        return __('payment::payment-configuration.resource.navigation_group');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('account.partner'))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('provider')->label('Cổng')->badge()
                    ->formatStateUsing(fn (?string $state) => \Modules\Payment\Entities\PartnerSePayAccount::PROVIDERS[$state ?: 'sepay'] ?? $state)
                    ->color(fn (?string $state) => match ($state) { 'pay2s' => 'info', 'manual' => 'warning', default => 'success' }),
                Tables\Columns\TextColumn::make('transaction_at')->label('Thời gian')->dateTime('d/m/Y H:i')->sortable()->placeholder('—'),
                Tables\Columns\TextColumn::make('account.partner.name')->label('Đối tác')->placeholder('Không xác định')->wrap(),
                Tables\Columns\TextColumn::make('payment_code')->label('Mã thanh toán')->searchable()->copyable()->placeholder('—'),
                Tables\Columns\TextColumn::make('amount')->label('Số tiền')->numeric(0, ',', '.')->suffix(' ₫')->sortable(),
                Tables\Columns\TextColumn::make('status')->label('Trạng thái')->badge()
                    ->formatStateUsing(fn (string $state) => static::STATUS[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'processed' => 'success', 'rejected' => 'danger', 'failed' => 'warning', default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('match')->label('Cách khớp')->badge()->color('info')->placeholder('Theo mã')
                    ->state(fn (SePayTransaction $record) => match ($record->payload['match'] ?? null) {
                        'amount_time' => 'Tự khớp theo số tiền',
                        'manual' => 'Admin gán tay',
                        default => null,
                    }),
                Tables\Columns\TextColumn::make('failure_reason')->label('Lý do')->wrap()->limit(120)->placeholder('—'),
                Tables\Columns\TextColumn::make('reference_code')->label('Mã tham chiếu')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label('Trạng thái')->options(static::STATUS),
                Tables\Filters\SelectFilter::make('provider')->label('Cổng')->options(\Modules\Payment\Entities\PartnerSePayAccount::PROVIDERS),
            ])
            ->actions([
                // Khách chuyển đúng tiền nhưng ghi sai nội dung (không có mã): gán giao dịch vào một yêu cầu đang chờ cùng số tiền → xác nhận đơn như khi tiền về đúng mã.
                Tables\Actions\Action::make('assign')
                    ->label('Gán vào đơn')
                    ->icon('heroicon-o-link')
                    ->color('success')
                    ->visible(fn (SePayTransaction $record) => $record->status === 'rejected' && ! $record->order_id && static::assignOptions($record) !== [])
                    ->modalHeading('Gán giao dịch vào đơn')
                    ->modalDescription(fn (SePayTransaction $record) => 'Giao dịch ' . number_format((int) $record->amount, 0, ',', '.') . ' ₫. Chỉ hiện các yêu cầu thanh toán đang chờ, còn hạn, cùng số tiền và cùng tài khoản nhận. Đơn đã hết hạn phải xác nhận thủ công ở màn sửa đơn.')
                    ->form(fn (SePayTransaction $record) => [
                        \Filament\Forms\Components\Select::make('link_id')->label('Đơn nhận khoản tiền này')->options(static::assignOptions($record))->required()->native(false),
                    ])
                    ->action(function (SePayTransaction $record, array $data): void {
                        $link = \Modules\Payment\Entities\SePayPaymentLink::query()->find($data['link_id']);
                        $result = $link ? app(\App\Services\Payment\SePayService::class)->assignTransaction($record, $link, auth()->user()?->email) : ['status' => 'rejected', 'reason' => 'Không tìm thấy yêu cầu thanh toán.'];

                        \Filament\Notifications\Notification::make()
                            ->title($result['status'] === 'processed' ? 'Đã gán giao dịch và xác nhận đơn' : 'Không gán được')
                            ->body($result['reason'])
                            ->{$result['status'] === 'processed' ? 'success' : 'danger'}()
                            ->persistent($result['status'] !== 'processed')
                            ->send();
                    }),
                Tables\Actions\Action::make('detail')
                    ->label('Chi tiết')
                    ->icon('heroicon-o-eye')
                    ->modalHeading('Dữ liệu cổng gửi về')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Đóng')
                    ->modalContent(fn (SePayTransaction $record) => new HtmlString(
                        '<pre style="white-space:pre-wrap;font-size:12px">' . e(json_encode($record->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '</pre>'
                    )),
            ])
            ->bulkActions([]);
    }

    /** @return array<int,string> id yêu cầu thanh toán => nhãn "Đơn #mã — người đặt — hạn" */
    public static function assignOptions(SePayTransaction $record): array
    {
        return app(\App\Services\Payment\SePayService::class)->assignableLinks($record)
            ->mapWithKeys(fn ($link) => [$link->id => 'Đơn #' . ($link->order?->order_code ?? $link->order_id) . ' — ' . ($link->order?->buyer_name ?: 'Khách') . ' — hạn ' . ($link->expires_at?->format('H:i d/m') ?? '—')])
            ->all();
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSePayTransactions::route('/')];
    }
}
