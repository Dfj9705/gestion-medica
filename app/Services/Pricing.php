<?php

namespace App\Services;

use App\Models\BranchRate;
use App\Models\Exam;
use App\Models\ExamProfile;
use App\Models\RateWindow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Pricing extends MasterData
{
    public function save(string $class, array $data, ?int $id = null): Model
    {
        $site = $this->site('rates.manage');
        abort_unless(in_array($class, [BranchRate::class, RateWindow::class], true), 403);

        return DB::transaction(function () use ($site, $class, $data, $id) {
            $org = $this->lock($site);
            $scope = ['organization_id' => $org->id, 'branch_id' => $site->id];
            $query = $class::where($scope);
            $item = $id ? (clone $query)->findOrFail($id) : new $class;
            if ($class === BranchRate::class) {
                $v = validator($data, ['exam_id' => 'required|integer', 'starts_on' => 'required|date_format:Y-m-d', 'ends_on' => 'nullable|date_format:Y-m-d|after_or_equal:starts_on', 'enabled' => 'required|boolean', 'special_price' => 'nullable|'.Catalog::MONEY])->validate();
                Exam::forOrg($org->id)->findOrFail($v['exam_id']);
                if ($id) {
                    $query->whereKeyNot($id);
                }
                $this->check(! $query->where('exam_id', $v['exam_id'])->where('starts_on', $v['starts_on'])->exists(), 'Ya existe una tarifa con ese inicio.');
            } else {
                foreach (['start_time', 'end_time'] as $key) {
                    if (strlen($data[$key] ?? '') === 5) {
                        $data[$key] .= ':00';
                    }
                }
                $v = validator($data, ['weekday' => 'nullable|required_without:holiday|prohibits:holiday|integer|between:1,7', 'holiday' => 'nullable|required_without:weekday|date_format:Y-m-d', 'start_time' => 'required|date_format:H:i:s', 'end_time' => 'required|date_format:H:i:s|different:start_time', 'active' => 'required|boolean'])->validate();
                $v += ['holiday' => null, 'weekday' => null];
            }
            $item->forceFill($scope + $v)->save();

            return $item;
        });
    }

    private function special(int $branch, CarbonImmutable $at): bool
    {
        $rows = RateWindow::whereBranchId($branch)->whereActive(true)->get();
        $time = $at->format('H:i:s');
        foreach ([$at, $at->subDay()] as $offset => $day) {
            $holiday = $rows->where('holiday', $day->toDateString());
            $windows = $holiday->isEmpty() ? $rows->where('weekday', $day->dayOfWeekIso) : $holiday;
            foreach ($windows as $w) {
                $night = $w->start_time > $w->end_time;
                if ($offset ? ($night && $time < $w->end_time) : ($time >= $w->start_time && ($night || $time < $w->end_time))) {
                    return true;
                }
            }
            if (! $offset && $holiday->isNotEmpty()) {
                return false;
            }
        }

        return false;
    }

    private function cents(string $value): int
    {
        [$whole,$fraction] = explode('.', $value);

        return (int) $whole * 100 + (int) $fraction;
    }

    public function quote(array $exams, array $profiles = [], ?CarbonImmutable $at = null, string $mode = 'auto', ?string $reason = null): array
    {
        $site = $this->site('rates.quote');
        $org = $site->brand->organization_id;
        validator(compact('exams', 'profiles', 'mode', 'reason'), ['exams.*' => 'integer|min:1', 'profiles.*' => 'integer|min:1', 'mode' => 'in:auto,regular,special', 'reason' => 'nullable|string|max:500'])->validate();
        if ($mode !== 'auto') {
            $this->site('rates.override');
            $this->check(filled($reason), 'Indique el motivo del cambio.');
        }
        $at = ($at ?? CarbonImmutable::now())->setTimezone('America/Guatemala');
        $day = $at->toDateString();
        $special = $mode === 'auto' ? $this->special($site->id, $at) : $mode === 'special';
        $total = 0;
        $covered = $lines = $packages = [];
        foreach (array_unique($profiles) as $id) {
            $p = ExamProfile::forOrg($org)->whereActive(true)->findOrFail($id);
            $packages[] = $p->only(['id', 'code', 'components', 'price']);
            $exams = array_merge($exams, $p->components);
            if ($p->price !== null) {
                $this->check(! array_intersect($covered, $p->components), 'Dos paquetes de precio fijo comparten exámenes.');
                $covered = array_merge($covered, $p->components);
                $total += $this->cents($p->price);
            }
        }
        $this->check(count($exams) > 0, 'Seleccione al menos un examen o perfil.');
        foreach (array_unique($exams) as $id) {
            $exam = Exam::forOrg($org)->findOrFail($id);
            $v = $exam->approved($day);
            $r = BranchRate::whereBranchId($site->id)->whereExamId($id)->where('starts_on', '<=', $day)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $day))->latest('starts_on')->first();
            $this->check($exam->active && $exam->category->active && $v && $r?->enabled, 'Examen sin habilitación vigente en esta sede.');
            $included = in_array((int) $id, $covered, true);
            $useSpecial = $special && $r->special_price !== null;
            $this->check($mode !== 'special' || $included || $useSpecial, 'Falta el precio especial.');
            $price = $included ? '0.00' : ($useSpecial ? $r->special_price : $v->price);
            $total += $this->cents($price);
            $lines[] = ['code' => $exam->code, 'exam_id' => $exam->id, 'version_id' => $v->id, 'rate_id' => $r->id, 'price' => $price, 'included' => $included, 'special' => ! $included && $useSpecial];
        }

        return compact('lines', 'packages', 'mode', 'reason') + ['branch_id' => $site->id, 'user_id' => auth()->id(), 'at' => $at->toIso8601String(), 'total' => sprintf('%d.%02d', intdiv($total, 100), $total % 100)];
    }
}
