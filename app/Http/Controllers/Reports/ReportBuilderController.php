<?php

namespace App\Http\Controllers\Reports;

use App\Exports\ListExport;
use App\Exports\Reports\ReportBuilderExport;
use App\Http\Controllers\Controller;
use App\Models\SavedReport;
use App\Services\Reports\ReportBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laporan → Laporan Kustom (report builder): susun laporan dari sumber data yang boleh dipakai,
 * tampilkan/ekspor, dan simpan sebagai favorit milik sendiri. Izin reports.builder.* di routes.
 */
class ReportBuilderController extends Controller
{
    public function __construct(private readonly ReportBuilder $builder) {}

    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        try {
            $definition = $this->builder->normalize($request->query(), $user);
        } catch (ValidationException $e) {
            // Kembali ke susunan bawaan sumber itu (bukan ke URL sebelumnya, yang bisa jadi URL yang sama).
            $sumber = $this->builder->sources($user)->has((string) $request->query('sumber')) ? $request->query('sumber') : null;

            return redirect()->route('reports.builder', array_filter(['sumber' => $sumber]))->withErrors($e->errors());
        }
        $list = ReportBuilderExport::fromRequest($request, $definition + $this->title($request));
        $source = ReportBuilder::source($definition['sumber']);

        return view('reports.builder', [
            'definition' => $definition,
            'list' => $list,
            'rows' => $list->paginate(50),
            'totals' => $list->totals(),
            'columns' => $list->resultColumns(),
            'sources' => $this->builder->sources($user)->map(fn (array $s) => $s['label']),
            'source' => $source,
            'groups' => ReportBuilder::groupsFor($definition['sumber']),
            'columnInfo' => collect($source['columns'])->map(fn (array $c) => [
                'label' => $c['label'], 'ops' => ReportBuilder::operatorsFor($c), 'options' => ReportBuilder::optionsFor($c),
                'type' => $c['type'],
            ]),
            'saved' => SavedReport::query()->where('user_id', $user->getKey())->orderBy('name')->get(),
            'current' => $request->filled('favorit') ? SavedReport::query()->where('user_id', $user->getKey())->find($request->integer('favorit')) : null,
        ]);
    }

    public function export(Request $request): Response
    {
        $definition = $this->builder->normalize($request->query(), $request->user());

        return ReportBuilderExport::fromRequest($request, $definition + $this->title($request))->download(ListExport::formatFrom($request));
    }

    /** Simpan susunan yang sedang tampil sebagai favorit (tanpa tanggal: periode dipilih saat dibuka). */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'definition' => ['required', 'string', 'max:5000']]);
        $definition = $this->builder->normalize((array) json_decode($data['definition'], true), $request->user());

        $saved = SavedReport::query()->updateOrCreate(
            ['user_id' => $request->user()->getKey(), 'name' => $data['name']],
            ['source' => $definition['sumber'], 'definition' => Arr::except($definition, ['dari', 'sampai'])],
        );

        return redirect()->route('reports.builder', $saved->definition + ['favorit' => $saved->getKey()])->with('success', "Laporan \"{$saved->name}\" disimpan di favorit.");
    }

    public function show(Request $request, SavedReport $savedReport): RedirectResponse
    {
        abort_unless($savedReport->user_id === $request->user()->getKey(), 404);

        return redirect()->route('reports.builder', $savedReport->definition + ['favorit' => $savedReport->getKey()]);
    }

    public function destroy(Request $request, SavedReport $savedReport): RedirectResponse
    {
        abort_unless($savedReport->user_id === $request->user()->getKey(), 404);
        $savedReport->delete();

        return redirect()->route('reports.builder')->with('success', "Favorit \"{$savedReport->name}\" dihapus.");
    }

    /** Judul ekspor = nama favorit yang sedang dibuka. @return array{judul?: string} */
    private function title(Request $request): array
    {
        $saved = $request->filled('favorit')
            ? SavedReport::query()->where('user_id', $request->user()->getKey())->find($request->integer('favorit'))
            : null;

        return $saved !== null ? ['judul' => $saved->name] : [];
    }
}
