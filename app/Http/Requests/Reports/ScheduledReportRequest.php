<?php

namespace App\Http\Requests\Reports;

use App\Models\ScheduledReport;
use App\Services\Reports\ScheduledReportService;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Jadwal laporan. Pengelompokan dipilih per laporan (groups[laporan]) supaya pilihan di form
 * sesuai laporan yang dipilih; penerima ditulis dipisah koma, titik koma, atau baris baru.
 */
class ScheduledReportRequest extends FormRequest
{
    public const MAX_RECIPIENTS = 10;

    public function authorize(): bool
    {
        return $this->user()->can($this->isMethod('POST') ? 'reports.schedules.create' : 'reports.schedules.update');
    }

    protected function prepareForValidation(): void
    {
        $recipients = preg_split('/[\s,;]+/', (string) $this->input('recipients_text', ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $this->merge([
            'recipients' => array_values(array_unique(array_map('mb_strtolower', $recipients))),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $catalog = app(ScheduledReportService::class)->catalog($this->user());
        $definition = $catalog->get((string) $this->input('report'));

        return [
            'name' => ['required', 'string', 'max:100'],
            'report' => ['required', 'string', Rule::in($catalog->keys()->all())],
            'period' => ['required', Rule::in(array_keys(config('scheduled-reports.periods')))],
            'frequency' => ['required', Rule::in(array_keys(ScheduledReport::FREQUENCIES))],
            'day_of_week' => ['nullable', 'required_if:frequency,weekly', 'integer', 'between:1,7'],
            'day_of_month' => ['nullable', 'required_if:frequency,monthly', 'integer', 'between:1,28'],
            'send_time' => ['required', 'date_format:H:i'],
            'format' => ['required', Rule::in($definition['formats'] ?? ['xlsx', 'pdf'])],
            'groups' => ['nullable', 'array'],
            'groups.*' => ['nullable', 'string', 'max:20'],
            'gudang' => ['nullable', 'integer', 'exists:warehouses,id'],
            'kategori' => ['nullable', 'integer', 'exists:categories,id'],
            'recipients' => ['required', 'array', 'min:1', 'max:'.self::MAX_RECIPIENTS],
            'recipients.*' => ['email:rfc'],
            'is_active' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $report = (string) $this->input('report');
            $group = $this->input("groups.{$report}");
            if ($validator->errors()->isEmpty() && $group !== null && $group !== '' && ! array_key_exists($group, ScheduledReportService::groups($report))) {
                $validator->errors()->add('groups', 'Pengelompokan tidak tersedia untuk laporan ini.');
            }
        }];
    }

    /** Kesalahan daftar penerima ditampilkan di kotak isiannya (recipients_text). */
    protected function failedValidation(ValidatorContract $validator): void
    {
        $errors = $validator->errors();
        $first = $errors->first('recipients') ?: collect($errors->get('recipients.*'))->flatten()->first();
        if ($first) {
            $errors->add('recipients_text', $first);
        }

        parent::failedValidation($validator);
    }

    /** @return array<string, mixed> data siap disimpan ScheduledReportService::save() */
    public function scheduleData(): array
    {
        $data = $this->validated();
        $report = $data['report'];
        $allowed = ScheduledReportService::definition($report)['filters'];

        $data['filters'] = array_filter(array_intersect_key([
            'kelompok' => $data['groups'][$report] ?? null,
            'gudang' => $data['gudang'] ?? null,
            'kategori' => $data['kategori'] ?? null,
        ], array_flip($allowed)), fn ($v) => $v !== null && $v !== '');
        $data['day_of_week'] = $data['frequency'] === 'weekly' ? (int) $data['day_of_week'] : null;
        $data['day_of_month'] = $data['frequency'] === 'monthly' ? (int) $data['day_of_month'] : null;

        return $data;
    }

    public function attributes(): array
    {
        return [
            'name' => 'nama jadwal', 'report' => 'laporan', 'period' => 'periode data', 'frequency' => 'frekuensi',
            'day_of_week' => 'hari', 'day_of_month' => 'tanggal', 'send_time' => 'jam kirim', 'format' => 'format',
            'recipients' => 'penerima', 'recipients.*' => 'email penerima', 'gudang' => 'gudang', 'kategori' => 'kategori',
        ];
    }

    public function messages(): array
    {
        return [
            'recipients.required' => 'Isi minimal satu email penerima.',
            'recipients.max' => 'Penerima paling banyak '.self::MAX_RECIPIENTS.' email.',
            'recipients.*.email' => 'Email penerima ":input" tidak valid.',
            'format.in' => 'Format ini tidak tersedia untuk laporan yang dipilih.',
        ];
    }
}
