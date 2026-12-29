<?php

namespace App\Http\Controllers;

use App\Models\PrivateDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function store(Request $request, int $site, string $module): RedirectResponse
    {
        $branch = $request->attributes->get('activeBranch');
        Gate::authorize('create', [PrivateDocument::class, $branch, $module]);
        $data = $request->validate(['name' => 'required|string|max:120', 'file' => 'required|file|mimes:pdf,png,jpg,jpeg|max:5120']);
        $path = $request->file('file')->store("documents/{$branch->id}", 'local');
        abort_unless($path, 500);
        try {
            DB::transaction(fn () => $branch->documents()->create(['module' => $module, 'name' => $data['name'], 'user_id' => $request->user()->id, 'path' => $path]));
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }

        return to_route('filament.admin.pages.dashboard')->with('status', 'Documento guardado en la sede activa.');
    }

    public function download(Request $request, int $site, int $document): StreamedResponse
    {
        $branch = $request->attributes->get('activeBranch');
        $file = $branch->documents()->findOrFail($document);
        Gate::authorize('view', [$file, $branch]);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($file->path), 404);

        return $disk->download($file->path, 'documento-'.$file->id.'.'.pathinfo($file->path, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function export(Request $request, int $site, string $module): StreamedResponse
    {
        $branch = $request->attributes->get('activeBranch');
        Gate::authorize('export', [PrivateDocument::class, $branch, $module]);

        return response()->streamDownload(function () use ($branch, $module) {
            $rows = $branch->documents()->where('module', $module)->select(['id', 'name', 'created_at'])->lazyById();
            echo json_encode($rows->all(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }, 'documentos.json', ['Content-Type' => 'application/json', 'Cache-Control' => 'private, no-store']);
    }
}
