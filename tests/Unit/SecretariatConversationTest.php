<?php

namespace Tests\Unit;

use App\Domain\ManagementSecretariat\SecretariatConversation;
use PHPUnit\Framework\TestCase;

final class SecretariatConversationTest extends TestCase
{
    public function test_report_and_follow_up_are_read_only_and_preserve_period(): void
    {
        $agent=new SecretariatConversation;
        $first=$agent->interpret('چه دستورهایی عقب افتاده‌اند؟',null,'all');
        $this->assertSame('report',$first['mode']);
        $next=$agent->interpret('فقط این هفته',$first,'all');
        $this->assertSame('report',$next['mode']);
        $this->assertSame($first['query'],$next['query']);
        $this->assertSame('week',$next['period']);
        $this->assertSame('operations',$agent->interpret('وضعیت پیگیری خودکار دبیر چیست؟',null,'all')['mode']);
    }
    public function test_executive_commands_are_not_treated_as_reports_or_sent(): void
    {
        $agent=new SecretariatConversation;
        foreach (['به واحد فنی بگو گزارش بده','دستور جدید ثبت کن','مهلت تغییر بده','هر روز گزارش در بله بفرست'] as $question) {
            $this->assertSame('action',$agent->interpret($question,null,'all')['mode'],$question);
        }
        $this->assertSame('followup',$agent->interpret('پیگیری کن',null,'all')['mode']);
        $this->assertSame('schedule',$agent->interpret('هر روز ساعت هشت گزارش روزانه بده',null,'all')['mode']);
        $this->assertSame('hello',$agent->interpret('سلام',null,'all')['mode']);
        $this->assertSame('clarify',$agent->interpret('متوجه نشدم',null,'all')['mode']);
    }
}
