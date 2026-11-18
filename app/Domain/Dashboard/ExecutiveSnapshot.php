<?php

namespace App\Domain\Dashboard;

use App\Domain\Hospitality\RoomInventory;
use App\Enums\AttendanceStatus;
use App\Enums\BookingStatus;
use App\Enums\DealStage;
use App\Enums\FormSubmissionStatus;
use App\Enums\TaskStatus;
use App\Models\AttendanceRecord;
use App\Models\Booking;
use App\Models\BookingCharge;
use App\Models\Deal;
use App\Models\FormSubmission;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;
use Morilog\Jalali\CalendarUtils;
use Morilog\Jalali\Jalalian;

/**
 * The numbers behind the animated management dashboard, shaped for the
 * browser (ECharts + count-up). Every section is built only when the user may
 * see the module it comes from (roles and the software package both count),
 * so a receptionist never gets the sales pipeline and a bronze installation
 * never gets a silver module's chart.
 */
class ExecutiveSnapshot
{
    public function __construct(private RoomInventory $inventory) {}

    /**
     * @return array{
     *     greeting: string,
     *     today: string,
     *     kpis: list<array<string, mixed>>,
     *     occupancy: array<string, mixed>|null,
     *     revenue: array<string, mixed>|null,
     *     bookings: array<string, mixed>|null,
     *     pipeline: array<string, mixed>|null,
     * }
     */
    public function forUser(User $user): array
    {
        $kpis = [];
        $occupancy = $revenue = $bookings = $pipeline = null;

        if ($user->can('bookings.view_any')) {
            [$occupancy, $occupancyKpi] = $this->occupancy();
            [$revenue, $revenueKpi] = $this->revenue();
            $bookings = $this->bookingStatuses();
            $kpis[] = $occupancyKpi;
            $kpis[] = $revenueKpi;
        }

        if ($user->can('deals.view_any')) {
            [$pipeline, $pipelineKpi] = $this->pipeline();
            $kpis[] = $pipelineKpi;
        }

        if ($user->can('form-submissions.view_any')) {
            $kpis[] = $this->approvalsKpi($user);
        }

        if ($user->can('tasks.view_any')) {
            $kpis[] = $this->tasksKpi();
        }

        if ($user->can('attendance-records.view_any')) {
            $kpis[] = $this->attendanceKpi();
        }

        return [
            'greeting' => $this->greeting($user),
            'today' => $this->persian(Jalalian::now()->format('%A %d %B %Y')),
            'kpis' => $kpis,
            'occupancy' => $occupancy,
            'revenue' => $revenue,
            'bookings' => $bookings,
            'pipeline' => $pipeline,
        ];
    }

    private function greeting(User $user): string
    {
        $hour = (int) now()->format('G');

        $part = match (true) {
            $hour < 12 => 'صبح بخیر',
            $hour < 15 => 'ظهر بخیر',
            $hour < 19 => 'عصر بخیر',
            default => 'شب بخیر',
        };

        return "{$part}، {$user->name}";
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function occupancy(): array
    {
        $summary = $this->inventory->summary();
        $sellable = (int) $summary['sellable'];
        $occupied = (int) $summary['occupied'];
        $percent = $sellable > 0 ? (int) round($occupied / $sellable * 100) : 0;

        $trend = collect(range(6, 0))->map(function (int $daysAgo) use ($sellable) {
            if ($sellable === 0) {
                return 0;
            }

            $day = today()->subDays($daysAgo);

            return (int) round(Booking::where('status', '!=', BookingStatus::Cancelled)
                ->where('check_in_date', '<=', $day)
                ->where('check_out_date', '>', $day)
                ->count() / $sellable * 100);
        })->all();

        return [
            ['percent' => $percent, 'occupied' => $occupied, 'sellable' => $sellable],
            [
                'key' => 'occupancy',
                'label' => 'نرخ اشغال امروز',
                'value' => $percent,
                'format' => 'percent',
                'hint' => $this->persian("{$occupied} از {$sellable} واحد پر است"),
                'tone' => $percent >= 70 ? 'good' : ($percent >= 40 ? 'warn' : 'muted'),
                'spark' => $trend,
            ],
        ];
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function revenue(): array
    {
        $days = collect(range(13, 0))->map(fn (int $daysAgo) => today()->subDays($daysAgo));

        $byDay = BookingCharge::query()
            ->whereHas('booking', fn ($query) => $query->where('status', BookingStatus::CheckedOut)
                ->whereBetween('actual_check_out_at', [$days->first()->copy()->startOfDay(), $days->last()->copy()->endOfDay()]))
            ->with('booking')
            ->get()
            ->groupBy(fn (BookingCharge $charge) => $charge->booking->actual_check_out_at->toDateString());

        $values = $days->map(fn (Carbon $day) => (int) $byDay->get($day->toDateString(), collect())
            ->sum(fn (BookingCharge $charge) => $charge->quantity * $charge->unit_amount))->all();

        $thisMonth = $this->monthlyRevenue(now());
        $lastMonth = $this->monthlyRevenue(now()->subMonthNoOverflow());
        $change = $lastMonth > 0 ? (int) round((($thisMonth - $lastMonth) / $lastMonth) * 100) : null;

        return [
            [
                'labels' => $days->map(fn (Carbon $day) => $this->persian(Jalalian::fromCarbon($day)->format('%d/%m')))->all(),
                'values' => $values,
            ],
            [
                'key' => 'revenue',
                'label' => 'درآمد اقامتی این ماه',
                'value' => $thisMonth,
                'format' => 'money',
                'suffix' => 'تومان',
                'hint' => match (true) {
                    $change === null => 'ماه گذشته دادهٔ کافی برای مقایسه نبود',
                    $change >= 0 => $this->persian("{$change}٪ بیشتر از ماه قبل"),
                    default => $this->persian(abs($change).'٪ کمتر از ماه قبل'),
                },
                'tone' => $change !== null && $change < 0 ? 'bad' : 'good',
                'spark' => $values,
            ],
        ];
    }

    private function monthlyRevenue(Carbon $month): int
    {
        return (int) BookingCharge::whereHas('booking', function ($query) use ($month) {
            $query->where('status', BookingStatus::CheckedOut)
                ->whereMonth('actual_check_out_at', $month->month)
                ->whereYear('actual_check_out_at', $month->year);
        })->get()->sum(fn (BookingCharge $charge) => $charge->quantity * $charge->unit_amount);
    }

    /**
     * @return array<string, mixed>
     */
    private function bookingStatuses(): array
    {
        $counts = Booking::query()
            ->selectRaw('status, count(*) as booking_count')
            ->groupBy('status')
            ->get()
            ->keyBy(fn ($row) => $row->status->value);

        $colors = ['gray' => '#94a3b8', 'warning' => '#f59e0b', 'info' => '#3b82f6', 'success' => '#10b981', 'danger' => '#ef4444'];

        $items = collect(BookingStatus::cases())->map(fn (BookingStatus $status) => [
            'name' => $status->getLabel(),
            'value' => (int) ($counts[$status->value]->booking_count ?? 0),
            'color' => $colors[$status->getColor()] ?? '#94a3b8',
        ]);

        return ['items' => $items->values()->all(), 'total' => (int) $items->sum('value')];
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function pipeline(): array
    {
        $stages = [DealStage::NewLead, DealStage::NeedsAssessment, DealStage::ProposalSent, DealStage::Negotiation];
        $deals = Deal::whereIn('stage', $stages)->get();

        $items = collect($stages)->map(fn (DealStage $stage) => [
            'name' => $stage->getLabel(),
            'value' => (int) $deals->where('stage', $stage)->sum('value'),
            'count' => $deals->where('stage', $stage)->count(),
        ])->all();

        return [
            ['items' => $items],
            [
                'key' => 'pipeline',
                'label' => 'ارزش پایپ‌لاین باز',
                'value' => (int) $deals->sum('value'),
                'format' => 'money',
                'suffix' => 'تومان',
                'hint' => $this->persian($deals->count().' معاملهٔ در جریان'),
                'tone' => 'info',
                'spark' => collect($items)->pluck('value')->all(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function approvalsKpi(User $user): array
    {
        $pending = FormSubmission::query()
            ->visibleTo($user)
            ->where('status', FormSubmissionStatus::PendingApproval)
            ->count();

        return [
            'key' => 'approvals',
            'label' => 'فرم‌های در انتظار تأیید',
            'value' => $pending,
            'format' => 'number',
            'hint' => $pending > 0 ? 'منتظر تصمیم شما' : 'همه چیز تأیید شده',
            'tone' => $pending > 0 ? 'warn' : 'good',
            'spark' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function tasksKpi(): array
    {
        $open = Task::whereNotIn('status', [TaskStatus::Done, TaskStatus::Cancelled]);
        $overdue = (clone $open)->whereNotNull('due_at')->where('due_at', '<', now())->count();
        $total = $open->count();

        return [
            'key' => 'tasks',
            'label' => 'تسک‌های عقب‌افتاده',
            'value' => $overdue,
            'format' => 'number',
            'hint' => $this->persian("از مجموع {$total} تسک باز"),
            'tone' => $overdue > 0 ? 'bad' : 'good',
            'spark' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function attendanceKpi(): array
    {
        $today = AttendanceRecord::whereDate('date', today())->get();
        $present = $today->where('status', AttendanceStatus::OnTime)->count() + $today->where('status', AttendanceStatus::Late)->count();
        $late = $today->where('status', AttendanceStatus::Late)->count();
        $absent = $today->where('status', AttendanceStatus::Absent)->count();

        return [
            'key' => 'attendance',
            'label' => 'حضور امروز',
            'value' => $present,
            'format' => 'number',
            'suffix' => 'نفر',
            'hint' => $this->persian("{$late} نفر تأخیر • {$absent} نفر غایب"),
            'tone' => $late + $absent > 0 ? 'warn' : 'good',
            'spark' => null,
        ];
    }

    private function persian(string $text): string
    {
        return CalendarUtils::convertNumbers($text);
    }
}
