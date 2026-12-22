<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Workspace;
use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function __invoke(Request $request, string $id): StreamedResponse
    {
        $file = Attachment::with('message.ticket')->where('scan_state', 'clean')->findOrFail($id);
        $message = $file->message;
        $ticket = $message->ticket;
        $user = $request->user();

        if ($message->visibility !== 'public' || (int) $ticket->customer_id !== $user->id) {
            $workspace = Workspace::findOrFail($ticket->workspace_id);
            StaffAccess::for($workspace, $user)->tickets()->findOrFail($ticket->id, ['id']);
        }

        $disk = Storage::disk('local');
        abort_unless($disk->exists($file->disk_key), 404);

        return $disk->download($file->disk_key, $file->display_name, [
            'Content-Type' => $file->media_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
