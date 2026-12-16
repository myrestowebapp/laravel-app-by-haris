<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class QuestionFileController extends Controller
{
    /** Pending uploads are kept in a folder per user, so ownership can be read from the path. */
    private function tempDirectory(): string
    {
        return 'question_files/temp/' . Auth::id();
    }

    /** Handle AJAX file upload */
    public function upload(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:10240'],
        ]);

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $originalName = $file->getClientOriginalName();
            
            // Generate a unique filename to avoid collisions before question_id is set.
            // The extension comes from the file's content, not from the name the browser sent.
            $filename = time() . '_' . Str::random(16) . '.' . $file->extension();
            $path = $file->storeAs($this->tempDirectory(), $filename, 'local');

            return response()->json([
                'success'       => true,
                'path'          => $path,
                'original_name' => $originalName,
                'file_type'     => $file->getClientOriginalExtension(),
                'file_size'     => $file->getSize(),
            ]);
        }

        return response()->json(['success' => false, 'message' => 'No file uploaded.'], 400);
    }

    /** Handle AJAX file deletion */
    public function delete(Request $request)
    {
        $request->validate([
            'path' => ['required', 'string'],
        ]);

        // Only the user's own pending uploads; anything else looks like a missing file
        $isOwnUpload = preg_match(
            '#^' . preg_quote($this->tempDirectory(), '#') . '/[A-Za-z0-9_]+\.[A-Za-z0-9]+\z#',
            $request->path
        );

        if ($isOwnUpload && Storage::disk('local')->exists($request->path)) {
            Storage::disk('local')->delete($request->path);
            return response()->json(['success' => true]);
        }

        return response()->json(['success' => false, 'message' => 'File not found.'], 404);
    }
}
