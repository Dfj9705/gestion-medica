<?php

namespace App\Services;

use App\Models\LabOrder;
use App\Models\LabSample;
use Com\Tecnick\Barcode\Barcode;
use Dompdf\Dompdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LabPrint extends MasterData
{
    private function download(string $html, string $name, string|array $size): StreamedResponse
    {
        $pdf = new Dompdf;
        $pdf->setPaper($size);
        $pdf->loadHtml('<meta charset="utf-8">'.$html, 'UTF-8');
        $pdf->render();
        $content = $pdf->output();

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, $name.'.pdf', ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }

    public function receipt(LabOrder $order): StreamedResponse
    {
        $site = $this->site('orders.manage');
        abort_unless($order->branch_id === $site->id && $order->number, 403);
        $html = view('panel.receipt', compact('order', 'site'))->render();

        return $this->download($html, 'solicitud-'.$order->number, Reception::settings($site)['format'] === 'ticket' ? [0, 0, 226.77, 680] : 'letter');
    }

    public function label(LabSample $s): StreamedResponse
    {
        $site = $this->site('samples.manage');
        abort_unless($s->branch_id === $site->id, 403);
        $mode = Reception::settings($site)['label'];
        $code = (string) $s->number;
        $html = 'Muestra '.e($code).'<br>Orden '.e($s->order->number).'<br>'.e($s->type).'<br>';
        foreach (['bar' => 'C128', 'qr' => 'QRCODE,M'] as $key => $type) {
            if (! in_array($mode, ['both', $key])) {
                continue;
            }
            $png = (new Barcode)->getBarcodeObj($type, $code, -4, $key === 'qr' ? -4 : 100)->getPngData(false);
            $html .= '<p><img width="'.($key === 'qr' ? 90 : 150).'" src="data:image/png;base64,'.base64_encode($png).'"></p>';
        }

        return $this->download($html, 'muestra-'.$code, [0, 0, 226.77, 320]);
    }
}
