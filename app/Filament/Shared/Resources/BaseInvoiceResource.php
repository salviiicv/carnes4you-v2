<?php

namespace App\Filament\Shared\Resources;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Invoice;
use App\Models\Store;
use App\Services\InvoiceService;
use App\Support\StoreAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

abstract class BaseInvoiceResource extends Resource
{
    protected const TIMEZONE = 'Europe/Madrid';

    protected static ?string $model = Invoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $modelLabel = 'factura';

    protected static ?string $pluralModelLabel = 'facturas';

    // Restringe las facturas a los establecimientos asignados al usuario.
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        $storeIds = StoreAccess::storeIds(auth()->user());

        return $storeIds === null
            ? $query
            : $query->whereIn('store_id', $storeIds);
    }

    // Las facturas solo se emiten mediante el servicio de facturación.
    public static function canCreate(): bool
    {
        return false;
    }

    // Emite una factura completa en sustitución de una simplificada
    public static function replaceInvoiceAction(): Action
    {
        return Action::make('replaceInvoice')
            ->label('Emitir factura sustitutiva')
            ->icon(Heroicon::OutlinedDocumentPlus)
            ->color('warning')
            ->authorize('replace')
            ->visible(
                fn (Invoice $record): bool => Gate::allows('replace', $record)
            )
            ->modalHeading('Emitir factura sustitutiva')
            ->modalDescription(
                'Se emitirá una factura completa con los datos fiscales del destinatario. '
                . 'La factura simplificada original quedará conservada como sustituida.'
            )
            ->modalSubmitActionLabel('Emitir factura')
            ->schema([
                TextInput::make('legal_name')
                    ->label('Nombre o razón social')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),

                TextInput::make('tax_id')
                    ->label('NIF')
                    ->required()
                    ->maxLength(30),

                TextInput::make('street')
                    ->label('Dirección')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),

                TextInput::make('postal_code')
                    ->label('Código postal')
                    ->required()
                    ->maxLength(20),

                TextInput::make('city')
                    ->label('Localidad')
                    ->required()
                    ->maxLength(100),

                TextInput::make('province')
                    ->label('Provincia')
                    ->required()
                    ->maxLength(100),

                TextInput::make('country')
                    ->label('Código de país')
                    ->default('ES')
                    ->required()
                    ->length(2),
            ])
            ->action(function (Invoice $record, array $data, Action $action): void {
                Gate::authorize('replace', $record->fresh());

                try {
                    $replacement = app(InvoiceService::class)
                        ->replaceSimplified($record->id, $data);
                } catch (ValidationException $e) {
                    Notification::make()
                        ->title('No se ha podido sustituir la factura')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();

                    $action->halt();

                    return;
                }

                $record->refresh();

                Notification::make()
                    ->title('Factura sustitutiva emitida')
                    ->body(sprintf(
                        'Se ha emitido la factura %s-%06d',
                        $replacement->series,
                        $replacement->number
                    ))
                    ->success()
                    ->send();
            });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(
                fn (Builder $query) => $query->with('order')
            )
            ->columns([
                TextColumn::make('series')
                    ->label('Serie')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('number')
                    ->label('Número')
                    ->formatStateUsing(
                        fn ($state): string => sprintf('%06d', $state)
                    )
                    ->sortable(),

                TextColumn::make('order.order_number')
                    ->label('Pedido')
                    ->searchable(),

                TextColumn::make('issuer.store_name')
                    ->label('Tienda'),

                TextColumn::make('invoice_type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(
                        fn (InvoiceType $state): string => match ($state) {
                            InvoiceType::Simplified => 'Simplificada',
                            InvoiceType::Full => 'Completa',
                            InvoiceType::Rectifying => 'Rectificativa',
                        }
                    )
                    ->color(
                        fn (InvoiceType $state): string => match ($state) {
                            InvoiceType::Simplified => 'gray',
                            InvoiceType::Full => 'info',
                            InvoiceType::Rectifying => 'warning',
                        }
                    ),

                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(
                        fn (InvoiceStatus $state): string => match ($state) {
                            InvoiceStatus::Issued => 'Emitida',
                            InvoiceStatus::Voided => 'Anulada',
                            InvoiceStatus::Replaced => 'Sustituida',
                        }
                    )
                    ->color(
                        fn (InvoiceStatus $state): string => match ($state) {
                            InvoiceStatus::Issued => 'success',
                            InvoiceStatus::Voided => 'danger',
                            InvoiceStatus::Replaced => 'warning',
                        }
                    ),

                TextColumn::make('issued_at')
                    ->label('Fecha de emisión')
                    ->dateTime('d/m/Y H:i', self::TIMEZONE)
                    ->sortable(),

                TextColumn::make('subtotal_net')
                    ->label('Base imponible')
                    ->money('EUR', locale: 'es')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('tax_amount')
                    ->label('IVA')
                    ->money('EUR', locale: 'es')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('total_gross')
                    ->label('Total')
                    ->money('EUR', locale: 'es')
                    ->sortable(),
            ])
            ->defaultSort('issued_at', 'desc')
            ->filters([
                SelectFilter::make('store_id')
                    ->label('Tienda')
                    ->options(function (): array {
                        $storeIds = StoreAccess::storeIds(auth()->user());

                        $query = Store::withTrashed()->orderBy('name');

                        if ($storeIds !== null) {
                            $query->whereIn('id', $storeIds);
                        }

                        return $query->pluck('name', 'id')->all();
                    })
                    ->searchable(),

                SelectFilter::make('invoice_type')
                    ->label('Tipo de factura')
                    ->options([
                        InvoiceType::Simplified->value => 'Simplificada',
                        InvoiceType::Full->value => 'Completa',
                        InvoiceType::Rectifying->value => 'Rectificativa',
                    ]),

                SelectFilter::make('status')
                    ->label('Estado')
                    ->options([
                        InvoiceStatus::Issued->value => 'Emitida',
                        InvoiceStatus::Voided->value => 'Anulada',
                        InvoiceStatus::Replaced->value => 'Sustituida',
                    ]),

                Filter::make('issued_at')
                    ->label('Fecha de emisión')
                    ->schema([
                        DatePicker::make('from')
                            ->label('Desde'),

                        DatePicker::make('until')
                            ->label('Hasta')
                            ->afterOrEqual('from'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'] ?? null,
                                fn (Builder $query, string $date) => $query
                                    ->where(
                                        'issued_at',
                                        '>=',
                                        Carbon::parse($date, self::TIMEZONE)
                                            ->startOfDay()
                                            ->utc()
                                    )
                            )
                            ->when(
                                $data['until'] ?? null,
                                fn (Builder $query, string $date) => $query
                                    ->where(
                                        'issued_at',
                                        '<',
                                        Carbon::parse($date, self::TIMEZONE)
                                            ->addDay()
                                            ->startOfDay()
                                            ->utc()
                                    )
                            );
                    }),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('Ver'),

                self::replaceInvoiceAction(),

                Action::make('downloadPdf')
                    ->label('Descargar PDF')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->visible(
                        fn (Invoice $record): bool => Gate::allows('download', $record)
                    )
                    ->url(
                        fn (Invoice $record): string => route('invoices.download', $record)
                    ),
            ])
            ->toolbarActions([]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Factura')
                    ->columns(3)
                    ->columnSpanFull()
                    ->components([
                        TextEntry::make('invoice_number')
                            ->label('Número de factura')
                            ->state(
                                fn (Invoice $record): string => sprintf(
                                    '%s-%06d',
                                    $record->series,
                                    $record->number
                                )
                            ),

                        TextEntry::make('invoice_type')
                            ->label('Tipo')
                            ->badge()
                            ->formatStateUsing(
                                fn (InvoiceType $state): string => match ($state) {
                                    InvoiceType::Simplified => 'Simplificada',
                                    InvoiceType::Full => 'Completa',
                                    InvoiceType::Rectifying => 'Rectificativa',
                                }
                            ),

                        TextEntry::make('status')
                            ->label('Estado')
                            ->badge()
                            ->formatStateUsing(
                                fn (InvoiceStatus $state): string => match ($state) {
                                    InvoiceStatus::Issued => 'Emitida',
                                    InvoiceStatus::Voided => 'Anulada',
                                    InvoiceStatus::Replaced => 'Sustituida',
                                }
                            )
                            ->color(
                                fn (InvoiceStatus $state): string => match ($state) {
                                    InvoiceStatus::Issued => 'success',
                                    InvoiceStatus::Voided => 'danger',
                                    InvoiceStatus::Replaced => 'warning',
                                }
                            ),

                        TextEntry::make('issued_at')
                            ->label('Fecha de emisión')
                            ->dateTime('d/m/Y H:i', self::TIMEZONE),

                        TextEntry::make('operation_at')
                            ->label('Fecha de operación')
                            ->dateTime('d/m/Y H:i', self::TIMEZONE)
                            ->placeholder('—'),

                        TextEntry::make('order.order_number')
                            ->label('Pedido'),
                    ]),

                Section::make('Desglose de IVA')
                    ->columnSpanFull()
                    ->components([
                        RepeatableEntry::make('taxLines')
                            ->label('')
                            ->columns(3)
                            ->schema([
                                TextEntry::make('vat_rate')
                                    ->label('Tipo de IVA')
                                    ->formatStateUsing(
                                        fn ($state): string => number_format(
                                            (float) $state,
                                            2,
                                            ',',
                                            '.'
                                        ) . ' %'
                                    ),

                                TextEntry::make('taxable_base')
                                    ->label('Base imponible')
                                    ->money('EUR', locale: 'es'),

                                TextEntry::make('tax_amount')
                                    ->label('Cuota de IVA')
                                    ->money('EUR', locale: 'es'),
                            ]),
                    ]),

                Section::make('Importes')
                    ->columns(3)
                    ->columnSpanFull()
                    ->components([
                        TextEntry::make('subtotal_net')
                            ->label('Base imponible')
                            ->money('EUR', locale: 'es'),

                        TextEntry::make('tax_amount')
                            ->label('IVA')
                            ->money('EUR', locale: 'es'),

                        TextEntry::make('total_gross')
                            ->label('Total')
                            ->money('EUR', locale: 'es'),
                    ]),

                Section::make('Documentos relacionados')
                    ->columns(2)
                    ->columnSpanFull()
                    ->visible(
                        fn (Invoice $record): bool =>
                            $record->replaces_invoice_id !== null
                            || $record->rectifies_invoice_id !== null
                            || $record->status === InvoiceStatus::Replaced
                    )
                    ->components([
                        TextEntry::make('replaced_invoice_number')
                            ->label('Factura sustituida')
                            ->state(function (Invoice $record): ?string {
                                $original = $record->replacedInvoice;

                                return $original
                                    ? sprintf('%s-%06d', $original->series, $original->number)
                                    : null;
                            })
                            ->visible(
                                fn (Invoice $record): bool =>
                                    $record->replaces_invoice_id !== null
                            ),

                        TextEntry::make('replacement_invoice_number')
                            ->label('Sustituida por')
                            ->state(function (Invoice $record): ?string {
                                $replacement = $record->replacements->first();

                                return $replacement
                                    ? sprintf('%s-%06d', $replacement->series, $replacement->number)
                                    : null;
                            })
                            ->visible(
                                fn (Invoice $record): bool =>
                                    $record->status === InvoiceStatus::Replaced
                            )
                            ->placeholder('—'),

                        TextEntry::make('rectified_invoice_number')
                            ->label('Factura rectificada')
                            ->state(function (Invoice $record): ?string {
                                $original = $record->rectifiedInvoice;

                                return $original
                                    ? sprintf('%s-%06d', $original->series, $original->number)
                                    : null;
                            })
                            ->visible(
                                fn (Invoice $record): bool =>
                                    $record->rectifies_invoice_id !== null
                            ),

                        TextEntry::make('rectification_reason')
                            ->label('Motivo de rectificación')
                            ->columnSpanFull()
                            ->visible(
                                fn (Invoice $record): bool =>
                                    $record->invoice_type === InvoiceType::Rectifying
                            ),
                    ]),

                Section::make('Emisor')
                    ->columns(3)
                    ->columnSpanFull()
                    ->components([
                        TextEntry::make('issuer.legal_name')
                            ->label('Razón social'),

                        TextEntry::make('issuer.tax_id')
                            ->label('NIF'),

                        TextEntry::make('issuer.store_name')
                            ->label('Tienda'),

                        TextEntry::make('issuer.street')
                            ->label('Dirección'),

                        TextEntry::make('issuer.postal_code')
                            ->label('Código postal'),

                        TextEntry::make('issuer.city')
                            ->label('Localidad'),

                        TextEntry::make('issuer.province')
                            ->label('Provincia'),

                        TextEntry::make('issuer.country')
                            ->label('País')
                            ->formatStateUsing(
                                fn (string $state): string => $state === 'ES'
                                    ? 'España'
                                    : $state
                            ),
                    ]),

                Section::make('Destinatario')
                    ->columns(3)
                    ->columnSpanFull()
                    ->components([
                        TextEntry::make('customer.legal_name')
                            ->label('Nombre o razón social')
                            ->placeholder('Consumidor final'),

                        TextEntry::make('customer.tax_id')
                            ->label('NIF')
                            ->placeholder('—'),

                        TextEntry::make('customer.street')
                            ->label('Dirección')
                            ->placeholder('—'),

                        TextEntry::make('customer.postal_code')
                            ->label('Código postal')
                            ->placeholder('—'),

                        TextEntry::make('customer.city')
                            ->label('Localidad')
                            ->placeholder('—'),

                        TextEntry::make('customer.province')
                            ->label('Provincia')
                            ->placeholder('—'),

                        TextEntry::make('customer.country')
                            ->label('País')
                            ->formatStateUsing(
                                fn (?string $state): ?string => $state === 'ES'
                                    ? 'España'
                                    : $state
                            )
                            ->placeholder('—')
                    ]),
            ]);
    }
}