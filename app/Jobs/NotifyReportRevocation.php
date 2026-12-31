<?php

namespace App\Jobs;

use App\Models\ReportDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class NotifyReportRevocation implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $deliveryId) {}

    public function handle(): void
    {
        $d = ReportDelivery::findOrFail($this->deliveryId);
        if ($d->notified_at || ! $d->notice_required_at || $d->channel !== 'email' || ! $d->report->revoked_at) {
            return;
        }
        if (in_array(config('mail.default'), ['array', 'log'])) {
            return;
        }
        Mail::raw('El informe '.$d->report->code().' ha perdido vigencia. Solicite información actualizada en la sucursal de origen.', fn ($m) => $m->to($d->recipient['email'])->subject('Aviso de actualización de documento'));
        $d->forceFill(['notified_at' => now()])->save();
    }
}
