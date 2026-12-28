<?php

namespace Tests\Unit;

use App\Domain\ManagementSecretariat\SecretariatQuestion;
use App\Domain\ManagementSecretariat\SecretariatConversation;
use PHPUnit\Framework\TestCase;

final class SecretariatQuestionTest extends TestCase
{
    public function test_exact_deadline_language_not_generic_report(): void
    {
        foreach ([
            'فقط اون کاری که موعد تاریخش فردا به من بده'=>'due_tomorrow',
            'چه کارهایی فردا داریم؟'=>'due_tomorrow',
            'موعد دستور پس فردا'=>'due_day_after',
            'چه کارهایی امروز باید انجام شود؟'=>'due_today',
            'چه دستورهایی موعدشان هفته آینده است؟'=>'due_next_week',
            'کارهایی که این هفته مهلت دارند'=>'due_this_week',
            'چه دستورهایی عقب افتاده‌اند؟'=>'overdue',
            'چه دستورهایی بدون گزارش مانده‌اند؟'=>'without_report',
            'دستورهای فوری'=>'urgent',
            'کارهای انجام نشده'=>'open',
            'کارهایی که امروز انجام شده‌اند'=>'closed',
            'چند دستور امروز ثبت شده؟'=>'all',
        ] as $q=>$focus) { $this->assertSame($focus,SecretariatQuestion::focus($q),$q); }
    }

    public function test_deadline_and_registration_period_are_distinct(): void
    {
        $agent=new SecretariatConversation;
        $first=$agent->interpret('فقط اون کاری که موعد تاریخش فردا به من بده',null,'all');
        $this->assertSame('report',$first['mode']);
        $this->assertSame('all',$first['period']);
        $this->assertSame('due_tomorrow',SecretariatQuestion::focus($first['query']));
        $today=$agent->interpret('فقط امروز',$first,'all');
        $this->assertSame('due_today',SecretariatQuestion::focus($today['query']));
        $registered=$agent->interpret('چند دستور امروز ثبت شده؟',null,'all');
        $this->assertSame('today',$registered['period']);
    }
}
