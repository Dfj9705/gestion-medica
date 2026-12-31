<?php

namespace App\Filament\Resources\Captures\Pages;

use App\Filament\Resources\Captures\CapturesResource;
use App\Models\ClinicalResult;
use App\Services\Results;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class Capture extends Page
{
    protected static string $resource = CapturesResource::class;

    protected string $view = 'panel.capture';

    protected static ?string $title = 'Capturar resultado';

    #[Locked]
    public int $result;

    #[Locked]
    public int $sequence;

    #[Locked]
    public string $stamp = '';

    public array $data = [];

    public function mount(int $task): void
    {
        CapturesResource::getEloquentQuery()->findOrFail($task);
        $r = app(Results::class)->open($task);
        $this->result = $r->id;
        $this->sequence = $r->sequence;
        $this->form->fill($r->payload);
        $this->stamp = $this->fingerprint();
    }

    private function fingerprint(): string
    {
        return hash('sha256', json_encode($this->data, JSON_THROW_ON_ERROR));
    }

    public function record(): ClinicalResult
    {
        $r = ClinicalResult::findOrFail($this->result);
        CapturesResource::getEloquentQuery()->findOrFail($r->lab_task_id);

        return $r;
    }

    public static function fields(ClinicalResult $r): array
    {
        $fields = [];
        foreach ($r->definition['parameters'] as $i => $p) {
            $key = "values.$i";
            $label = trim((filled($p['group'] ?? null) ? $p['group'].' · ' : '').$p['name'].' '.($p['unit'] ?? ''));
            if (in_array($i, $r->payload['changed'] ?? [])) {
                $label .= ' · Nueva captura requerida';
            }
            $field = match ($p['type']) {
                'file' => FileUpload::make("$key.upload")->storeFiles(false)->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->maxSize(10240)->previewable(false)->downloadable(false),
                'choice' => Select::make("$key.value")->options(array_combine($p['options'], $p['options'])),
                'number' => TextInput::make("$key.value")->inputMode('decimal')->live(onBlur: true)->afterStateUpdated(fn ($set) => $set('critical_ack', false)),
                default => Textarea::make("$key.value")
            };
            $fields[] = $field->label($label)->helperText(function ($get) use ($p, $key, $r, $i) {
                [$flag,$critical] = app(Results::class)->flags($p, $get("$key.value"));

                return trim(($p['applied']['reference'] ?? '').' '.$flag.($critical ? ' · Advertencia de valor crítico' : '').(isset($r->payload['values'][$i]['file']) ? ' Archivo guardado. Subir otro lo sustituye.' : ''));
            });
            $fields[] = TextInput::make("$key.public")->label('Observación del parámetro');
            $fields[] = TextInput::make("$key.internal")->label('Nota interna del parámetro');
        }
        foreach (['public' => 'Observación del examen', 'internal' => 'Nota interna del examen', 'order_public' => 'Observación de la orden', 'order_internal' => 'Nota interna de la orden'] as $k => $label) {
            $fields[] = Textarea::make($k)->label($label)->rows(2);
        }
        $fields[] = Checkbox::make('critical_ack')->label('Confirmo que revisé la advertencia de valor crítico')->visible(function ($get) use ($r) {
            foreach ($r->definition['parameters'] as $i => $p) {
                if (app(Results::class)->flags($p, $get("values.$i.value"))[1]) {
                    return true;
                }
            }

            return false;
        });

        return $fields;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(self::fields($this->record()))->statePath('data');
    }

    public function autosave(): void
    {
        $r = $this->record();
        if (! $r->busy() || $r->sequence !== $this->sequence || $r->locked_by !== auth()->id()) {
            $this->redirect(CapturesResource::getUrl());

            return;
        }
        if (app(Results::class)->changed($r)) {
            if ($this->stamp !== $this->fingerprint()) {
                $old = $this->sequence;
                $this->save(false, true);
                if ($old === $this->sequence) {
                    return;
                }
            }
            $this->redirect(CapturesResource::getUrl('capture', ['task' => $r->lab_task_id]));

            return;
        }
        if ($this->stamp !== $this->fingerprint()) {
            $this->save(false, true);
        }
    }

    public function save(bool $submit = false, bool $automatic = false): void
    {
        try {
            $r = app(Results::class)->save($this->result, $this->sequence, $this->form->getState(), $submit);
        } catch (ValidationException $e) {
            Notification::make()->danger()->title($e->validator->errors()->first())->send();

            return;
        }
        $this->sequence = $r->sequence;
        if ($submit) {
            $this->redirect(CapturesResource::getUrl());

            return;
        }
        $this->form->fill($r->payload);
        $this->stamp = $this->fingerprint();
        if (! $automatic) {
            Notification::make()->success()->title('Borrador guardado')->send();
        }
    }
}
