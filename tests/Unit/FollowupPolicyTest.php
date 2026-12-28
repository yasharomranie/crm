<?php

namespace Tests\Unit;

use App\Domain\ManagementSecretariat\FollowupPolicy;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

final class FollowupPolicyTest extends TestCase
{
    public function test_half_time_then_configured_escalation(): void
    {
        $at=Carbon::parse('2026-12-28 08:00:00','Asia/Tehran');
        $this->assertSame('unknown',FollowupPolicy::stage(null,$at,8));
        $this->assertSame('waiting',FollowupPolicy::stage($at,$at->copy()->addHours(3),8));
        $this->assertSame('followup',FollowupPolicy::stage($at,$at->copy()->addHours(4),8));
        $this->assertSame('escalate',FollowupPolicy::stage($at,$at->copy()->addHours(8),8));
        $this->assertSame('waiting',FollowupPolicy::stage($at,$at->copy()->subHour(),8));
    }

    public function test_consolidation_keeps_distinct_lifecycle_notices_and_best_recurring_reason(): void
    {
        $result=FollowupPolicy::consolidate([[1,'assigned','event:1'],[1,'due_today','date:1'],[1,'receipt_followup','date:1'],[1,'overdue','date:1'],[2,'unreceived','date:1'],[2,'blocked_review','date:1'],[2,'blocked_review','date:1']]);
        $this->assertSame([[1,'assigned','event:1'],[1,'receipt_followup','date:1'],[2,'blocked_review','date:1']],$result);
    }
}
