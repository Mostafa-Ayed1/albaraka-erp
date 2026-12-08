<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Spatie\Activitylog\Models\Activity;

class ActivityLogPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'سجل النشاط';

    protected static ?string $title = 'سجل النشاط والتغييرات';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.pages.activity-log';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('activity_log.view') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Activity::query()->with(['causer', 'subject'])->latest('id'))
            ->columns([
                TextColumn::make('created_at')
                    ->label('الوقت')
                    ->dateTime('Y-m-d H:i:s')
                    ->sortable(),
                TextColumn::make('description')
                    ->label('الحدث')
                    ->badge()
                    ->searchable(),
                TextColumn::make('causer.name')
                    ->label('بواسطة')
                    ->placeholder('النظام'),
                TextColumn::make('subject_type')
                    ->label('السجل')
                    ->formatStateUsing(fn (?string $state, Activity $record): string => $state ? class_basename($state) . ' #' . $record->subject_id : '—'),
                TextColumn::make('properties')
                    ->label('التفاصيل')
                    ->formatStateUsing(fn (mixed $state): string => json_encode($state, JSON_UNESCAPED_UNICODE) ?: '—')
                    ->limit(60)
                    ->wrap(),
            ]);
    }
}
