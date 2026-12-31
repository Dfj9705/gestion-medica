<?php

namespace App\Services;

use App\Jobs\NotifyReportRevocation;
use App\Models\Branch;
use App\Models\ClinicalReport;
use App\Models\ClinicalResult;
use App\Models\LabOrder;
use App\Models\Physician;
use App\Models\ReportDelivery;
use App\Models\ReportProfile;
use App\Models\ResultFile;
use Com\Tecnick\Barcode\Barcode;
use Dompdf\Dompdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Reports extends MasterData
{
    public function profile(string $kind, array $data): ReportProfile
    {
        $personal = $kind === 'professional';
        $site = $this->site($personal ? 'reports.sign' : 'reports.design');
        $keys = ['branch_id' => $site->id, 'kind' => $personal ? 'professional' : 'institution', 'user_id' => $personal ? auth()->id() : null];
        $profile = ReportProfile::where($keys)->first() ?? new ReportProfile;
        $fields = $personal ? ['title' => 'required|string|max:120', 'registration' => 'required|string|max:80'] : ['color' => 'required|regex:/^#[0-9a-fA-F]{6}$/', 'header' => 'nullable|string|max:300', 'footer' => 'nullable|string|max:300', 'contact' => 'nullable|string|max:255'];
        $v = validator($data, $fields)->validate();
        foreach ($personal ? ['signature', 'seal'] : ['logo'] as $field) {
            $image = $data[$field] ?? null;
            if ($image) {
                validator(['image' => $image], ['image' => 'image|mimes:jpg,jpeg,png|max:1024|dimensions:max_width=2400,max_height=2400'])->validate();
                $v[$field] = 'data:'.$image->getMimeType().';base64,'.base64_encode($image->get());
            } else {
                $v[$field] = $profile->details[$field] ?? null;
            }
            $this->check(! $personal || filled($v[$field]), 'Se requieren imágenes de firma y sello.');
        }
        $profile->forceFill($keys + ['organization_id' => $site->brand->organization_id, 'details' => $v])->save();

        return $profile;
    }

    public function revoke(LabOrder $order, string $reason): void
    {
        foreach (ClinicalReport::whereLabOrderId($order->id)->whereNull('revoked_at')->get() as $report) {
            $report->forceFill(['revoked_at' => now(), 'reason' => $reason])->save();
            foreach (ReportDelivery::whereClinicalReportId($report->id)->get() as $delivery) {
                $delivery->forceFill(['notice_required_at' => now()])->save();
                if ($delivery->channel === 'email' && filled($delivery->recipient['email'] ?? null)) {
                    NotifyReportRevocation::dispatch($delivery->id)->afterCommit();
                }
            }
        }
    }

    public function issue(LabOrder $order): void
    {
        $tasks = $order->tasks()->where('status', '!=', 'Anulado')->with('currentResult')->get();
        if ($tasks->isEmpty() || ! $tasks->every(fn ($t) => $t->status === 'Autorizado' && $t->currentResult?->status === 'Autorizado')) {
            return;
        }
        $results = $tasks->map(fn ($t) => $t->currentResult);
        $last = ClinicalReport::whereLabOrderId($order->id)->latest('revision')->first();
        if ($last && ! $last->revoked_at) {
            return;
        }
        $branch = Branch::findOrFail($order->branch_id);
        $style = ReportProfile::whereBranchId($branch->id)->whereKind('institution')->first()?->details ?? [];
        $number = $last?->number ?? app(DocumentSequence::class)->next($order->organization, 'clinical_report');
        $revision = 1 + ($last?->revision ?? 0);
        $token = bin2hex(random_bytes(32));
        $summary = ['branch' => $branch->name, 'professionals' => $results->map(fn ($r) => $r->signer['name'])->unique()->values()->all(), 'date' => now('America/Guatemala')->format('d/m/Y H:i')];
        $qr = (new Barcode)->getBarcodeObj('QRCODE,M', rtrim(config('app.url'), '/').'/verificar/'.$token, -5, -5)->getPngData(false);
        $qr = base64_encode($qr);
        $code = sprintf('INF-%06d-V%d', $number, $revision);
        $physician = Physician::find($order->input['physician_id'] ?? null);
        $pdf = new Dompdf;
        $pdf->setPaper('letter');
        $pdf->loadHtml(view('panel.clinical-report', compact('summary', 'style', 'branch', 'results', 'order', 'code', 'qr', 'revision', 'physician'))->render(), 'UTF-8');
        $pdf->render();
        $pdf->getCanvas()->page_text(36, 762, $code.'   |   Página {PAGE_NUM} de {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans', 'normal'), 8);
        ClinicalReport::forceCreate(compact('token', 'number', 'revision', 'summary') + ['organization_id' => $order->organization_id, 'branch_id' => $branch->id, 'lab_order_id' => $order->id, 'result_ids' => $results->pluck('id')->all(), 'pdf' => base64_encode($pdf->output())]);
        $order->forceFill(['status' => 'Completada'])->save();
    }

    public function downloadable(int $id): ClinicalReport
    {
        $site = $this->site('reports.deliver');
        $r = ClinicalReport::whereBranchId($site->id)->whereNull('revoked_at')->findOrFail($id);
        abort_unless($r->order->deliverable(), 403);

        return $r;
    }

    public function download(int $id, ?int $file = null): StreamedResponse
    {
        $r = $this->downloadable($id);
        $mime = 'application/pdf';
        $data = $r->pdf;
        $name = $r->code().'.pdf';
        if ($file) {
            $attachment = ResultFile::findOrFail($file);
            $valid = ClinicalResult::whereKey($r->result_ids)->get()->contains(fn ($result) => in_array($file, array_column($result->payload['values'], 'file'), true));
            abort_unless($valid, 403);
            $data = $attachment->content;
            $mime = $attachment->mime;
            $name = 'original-'.$file.'.'.match ($mime) {
                'image/png' => 'png','image/jpeg' => 'jpg',default => 'pdf'
            };
        }
        Audit::record('download', $attachment ?? $r);

        return response()->streamDownload(function () use ($data) {
            echo base64_decode($data);
        }, $name, ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store']);
    }

    public function deliver(int $id, int $index, string $channel): void
    {
        DB::transaction(function () use ($id, $index, $channel) {
            $this->lock($this->site('reports.deliver'));
            $r = $this->downloadable($id);
            $recipient = $r->order->input['recipients'][$index] ?? null;
            $this->check($recipient && in_array($channel, $recipient['channels'], true), 'Canal no habilitado para este destinatario.');
            ReportDelivery::forceCreate(['organization_id' => $r->organization_id, 'branch_id' => $r->branch_id, 'clinical_report_id' => $id, 'recipient' => $recipient, 'channel' => $channel, 'user_id' => auth()->id()]);
        });
    }

    public function notified(int $id): void
    {
        $site = $this->site('reports.deliver');
        $d = ReportDelivery::whereBranchId($site->id)->whereNotNull('notice_required_at')->whereNull('notified_at')->findOrFail($id);
        $d->forceFill(['notified_by' => auth()->id(), 'notified_at' => now()])->save();
    }

    public function verify(string $token): Response
    {
        $r = ClinicalReport::whereToken($token)->firstOrFail();
        $current = ClinicalReport::whereLabOrderId($r->lab_order_id)->whereNull('revoked_at')->first();

        return response()->view('panel.verify', ['code' => $r->code(), 'summary' => $r->summary, 'revoked' => (bool) $r->revoked_at, 'current' => $current?->code(), 'date' => $current?->summary['date'] ?? null])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex')->header('Referrer-Policy', 'no-referrer');
    }
}
