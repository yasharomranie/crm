<?php

namespace App\Filament\Resources\Contractors;

use App\Enums\ContractorType;
use App\Filament\Resources\Contractors\Pages\ManageContractors;
use App\Filament\Support\FieldHelp;
use App\Models\Contractor;
use App\Rules\ContractorIdentifier;
use App\Rules\UniqueContractorValue;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * "پیمانکاران": the holding's contractor registry. Each contractor belongs to
 * one company, or is shared by all (company left empty). Forms and contracts
 * will pick from this list instead of typing a contractor's details again.
 */
class ContractorResource extends Resource
{
    protected static ?string $model = Contractor::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static string|\UnitEnum|null $navigationGroup = 'حقوقی و قرارداد';

    protected static ?string $modelLabel = 'پیمانکار';

    protected static ?string $pluralModelLabel = 'پیمانکاران';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('company_id')
                    ->label('شرکت')
                    ->relationship('company', 'name')
                    ->searchable()
                    ->preload()
                    ->live()
                    ->placeholder('مشترک بین همهٔ شرکت‌ها')
                    ->hintAction(FieldHelp::make('contractors.company_id')),
                Select::make('legal_type')
                    ->label('نوع')
                    ->options(ContractorType::class)
                    ->default(ContractorType::Legal)
                    ->required()
                    ->live()
                    ->native(false)
                    ->hintAction(FieldHelp::make('contractors.legal_type')),
                TextInput::make('name')
                    ->label('نام پیمانکار')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull()
                    ->rules(fn (Get $get, ?Model $record): array => [
                        new UniqueContractorValue('name_key', filled($get('company_id')) ? (int) $get('company_id') : null, $record?->getKey()),
                    ])
                    ->hintAction(FieldHelp::make('contractors.name')),
                TextInput::make('national_id')
                    ->label('شناسه ملی / کد ملی')
                    ->maxLength(32)
                    ->rules(fn (Get $get, ?Model $record): array => [
                        new ContractorIdentifier(ContractorIdentifier::NATIONAL_ID, $get('legal_type')),
                        new UniqueContractorValue('national_id', filled($get('company_id')) ? (int) $get('company_id') : null, $record?->getKey()),
                    ])
                    ->hintAction(FieldHelp::make('contractors.national_id')),
                TextInput::make('economic_code')
                    ->label('کد اقتصادی')
                    ->maxLength(32)
                    ->hintAction(FieldHelp::make('contractors.economic_code')),
                TextInput::make('registration_number')
                    ->label('شمارهٔ ثبت')
                    ->maxLength(32)
                    ->hintAction(FieldHelp::make('contractors.registration_number')),
                TextInput::make('phone')
                    ->label('تلفن')
                    ->maxLength(32)
                    ->hintAction(FieldHelp::make('contractors.phone')),
                TextInput::make('representative_name')
                    ->label('نمایندهٔ قانونی / امضاکننده')
                    ->maxLength(255)
                    ->hintAction(FieldHelp::make('contractors.representative_name')),
                TextInput::make('representative_role')
                    ->label('سمت نماینده')
                    ->maxLength(255)
                    ->hintAction(FieldHelp::make('contractors.representative_role')),
                TextInput::make('address')
                    ->label('نشانی')
                    ->maxLength(255)
                    ->columnSpanFull()
                    ->hintAction(FieldHelp::make('contractors.address')),
                TextInput::make('iban')
                    ->label('شمارهٔ شبا')
                    ->maxLength(40)
                    ->placeholder('IR...')
                    ->rules([new ContractorIdentifier(ContractorIdentifier::IBAN)])
                    ->hintAction(FieldHelp::make('contractors.iban')),
                Toggle::make('is_active')
                    ->label('فعال')
                    ->default(true)
                    ->hintAction(FieldHelp::make('contractors.is_active')),
                Textarea::make('notes')
                    ->label('توضیحات')
                    ->rows(3)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('نام پیمانکار')->searchable(),
                TextColumn::make('legal_type')->label('نوع')->badge(),
                TextColumn::make('company.name')->label('شرکت')->placeholder('مشترک')->searchable(),
                TextColumn::make('national_id')->label('شناسه ملی')->placeholder('—')->searchable(),
                TextColumn::make('phone')->label('تلفن')->placeholder('—'),
                TextColumn::make('representative_name')->label('نماینده')->placeholder('—'),
                IconColumn::make('is_active')->label('فعال')->boolean(),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('company_id')->label('شرکت')->relationship('company', 'name'),
                SelectFilter::make('legal_type')->label('نوع')->options(ContractorType::class),
                TernaryFilter::make('is_active')->label('فعال'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageContractors::route('/'),
        ];
    }
}
