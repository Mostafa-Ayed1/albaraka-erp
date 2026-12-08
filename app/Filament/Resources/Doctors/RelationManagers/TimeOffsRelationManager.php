<?php

namespace App\Filament\Resources\Doctors\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TimeOffsRelationManager extends RelationManager
{
    protected static string $relationship = 'timeOffs';

    protected static ?string $title = 'الإجازات والتوقفات';

    protected static ?string $modelLabel = 'إجازة';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                DatePicker::make('date_from')
                    ->label('من تاريخ')
                    ->required(),
                DatePicker::make('date_to')
                    ->label('إلى تاريخ')
                    ->required()
                    ->afterOrEqual('date_from'),
                TextInput::make('reason')
                    ->label('السبب')
                    ->maxLength(200)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('date_from')
                    ->label('من')
                    ->date('Y-m-d')
                    ->sortable(),
                TextColumn::make('date_to')
                    ->label('إلى')
                    ->date('Y-m-d')
                    ->sortable(),
                TextColumn::make('reason')
                    ->label('السبب'),
            ])
            ->headerActions([
                CreateAction::make()->label('إضافة إجازة'),
            ])
            ->recordActions([
                EditAction::make()->label('تعديل'),
                DeleteAction::make()->label('حذف'),
            ]);
    }
}
