<?php

declare(strict_types=1);

namespace Phattarachai\MailLogLaravel\Http\Controllers;

use Illuminate\Http\Request;
use Phattarachai\MailLogLaravel\Models\MailLogGroup;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AttachmentController
{
    public function show(Request $request, MailLogGroup $group, string $media): BinaryFileResponse
    {
        $media = $group->media()->whereKey($media)->first();

        abort_unless($media instanceof Media, 404);

        return response()->download(
            $media->getPath(),
            $media->file_name,
            ['Content-Type' => $media->mime_type ?: 'application/octet-stream'],
        );
    }
}
