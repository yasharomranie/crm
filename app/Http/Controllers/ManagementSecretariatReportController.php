<?php

namespace App\Http\Controllers;

use App\Domain\ManagementSecretariat\DirectiveReportQuery;
use Illuminate\Http\Request;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

class ManagementSecretariatReportController extends Controller
{
    private const HEADERS=['شماره دستور','عنوان','مرجع صدور','واحد','مسئول','اولویت','وضعیت','مهلت','پیشرفت'];

    private function row($r): array
    {
        return [$r->public_id,$r->title,$r->issuer?->name ?? '—',$r->department?->name ?? '—',$r->assignee?->name ?? '—',
            ['normal'=>'عادی','important'=>'مهم','urgent'=>'فوری','critical'=>'بحرانی'][$r->priority] ?? $r->priority,
            $r->status->label(),$r->due_at?->toJalali() ?? '—',(string)$r->progress.'٪'];
    }

    public function pdf(Request $request,DirectiveReportQuery $reports)
    {
        abort_unless($request->user()?->can('management-secretariat-dashboard.access'),403);
        $query=$reports->list($request->user(),$request->query())->with(['issuer','department','assignee']);
        $total=(clone $query)->count();
        return response()->view('reports.print',[
            'title'=>'گزارش دستورات مدیریت'.($total>500?' — ۵۰۰ ردیف اول، خروجی اکسل شامل همه ردیف‌هاست':''),
            'labels'=>self::HEADERS,'rows'=>$query->orderBy('id')->limit(500)->get()->map(fn($r)=>$this->row($r)),
            'generatedBy'=>$request->user()->name,
        ])->header('Cache-Control','private, no-store');
    }

    public function excel(Request $request,DirectiveReportQuery $reports)
    {
        abort_unless($request->user()?->can('management-secretariat-dashboard.access'),403);
        $query=$reports->list($request->user(),$request->query())->with(['issuer','department','assignee']);
        return response()->streamDownload(function () use ($query): void {
            $path=tempnam(sys_get_temp_dir(),'secretariat-report-');
            $writer=new Writer;
            try {
                $writer->openToFile($path);
                $writer->addRow(Row::fromValues(self::HEADERS,(new Style)->setFontBold()->setBackgroundColor('F3F4F6')));
                foreach($query->lazyById(200) as $record) {
                    // OpenSpout treats strings beginning with "=" as formulas; neutralize all spreadsheet formula prefixes.
                    $row=array_map(fn($value)=>preg_match('/^[\s]*[=+@-]/u',(string)$value) ? "'".$value : (string)$value,$this->row($record));
                    $writer->addRow(Row::fromValues($row));
                }
                $writer->close();
                readfile($path);
            } finally { @unlink($path); }
        },'management-secretariat.xlsx',['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Cache-Control'=>'private, no-store']);
    }
}
