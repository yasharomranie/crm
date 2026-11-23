<?php

namespace App\Filament\Widgets;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Task;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class MyUrgentTasksWidget extends TableWidget
{
    protected static ?int $sort = -20;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->check() && TaskResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('وظایف فوری و مهم من')
            ->query(fn (): Builder => TaskResource::getEloquentQuery()
                ->when(! static::canView(), fn (Builder $query): Builder => $query->whereRaw('1 = 0'))
                ->where('assigned_to', auth()->id())
                ->where('priority', TaskPriority::UrgentImportant)
                ->whereIn('status', [TaskStatus::Todo, TaskStatus::InProgress, TaskStatus::Overdue])
                ->whereNotNull('due_at')
                ->orderBy('due_at')
                ->orderBy('id')
                ->limit(10))
            ->columns([
                TextColumn::make('title')->label('وظیفه')->wrap(),
                TextColumn::make('due_at')
                    ->label('مهلت')
                    ->jalaliDateTime('Y/m/d H:i')
                    ->color(fn (Task $record): ?string => $record->due_at->isPast() ? 'danger' : null),
                TextColumn::make('status')->label('وضعیت')->badge(),
            ])
            ->recordUrl(fn (Task $record): ?string => TaskResource::canEdit($record)
                ? TaskResource::getUrl('edit', ['record' => $record])
                : null)
            ->emptyStateHeading('وظیفهٔ فوری و مهمِ دارای مهلت ندارید')
            ->paginated(false);
    }
}
