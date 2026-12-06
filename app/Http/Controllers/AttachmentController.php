<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AttachmentController extends Controller
{
    private const TYPES = ['orders', 'contracts', 'partners', 'invoices', 'order', 'contract', 'partner', 'kontrak'];
    private const ROLES = ['super_admin', 'director', 'finance', 'operations'];

    private function authorizeAccess(): void
    {
        abort_unless(auth()->user()->hasRole(self::ROLES), 403);
    }

    public function store(Request $request, string $type, int $id)
    {
        $this->authorizeAccess();
        abort_unless(in_array($type, self::TYPES, true), 404);

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'category' => ['nullable', 'string', 'max:50'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $file = $request->file('file');
        $path = $file->store('attachments/' . $type . '/' . $id, 'local'); // privat

        DB::table('attachments')->insert([
            'attachable_type' => $type,
            'attachable_id' => $id,
            'disk' => 'local',
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'uploaded_by' => auth()->id(),
            'category' => $validated['category'] ?? null,
            'note' => $validated['note'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Lampiran diunggah.');
    }

    public function download(int $attachment)
    {
        $this->authorizeAccess();
        $row = DB::table('attachments')->where('id', $attachment)->first();
        abort_unless($row, 404);
        abort_unless(Storage::disk($row->disk ?: 'local')->exists($row->path), 404);

        return Storage::disk($row->disk ?: 'local')->download($row->path, $row->original_name ?: basename($row->path));
    }

    public function destroy(int $attachment)
    {
        $this->authorizeAccess();
        $row = DB::table('attachments')->where('id', $attachment)->first();
        abort_unless($row, 404);
        Storage::disk($row->disk ?: 'local')->delete($row->path);
        DB::table('attachments')->where('id', $attachment)->delete();

        return back()->with('success', 'Lampiran dihapus.');
    }
}
