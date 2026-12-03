<?php

namespace App\Http\Controllers;

use App\Models\LegalDocument;
use App\Services\OgMeta;
use App\Support\LegalDefaults;
use App\Support\LegalHtmlSanitizer;
use Inertia\Inertia;
use Inertia\Response;

class PublicLegalController extends Controller
{
    /**
     * Any public information page. Readable without logging in, so reviewers and visitors can always reach it.
     */
    public function show(string $slug, LegalHtmlSanitizer $sanitizer, OgMeta $meta): Response
    {
        $document = LegalDocument::forSlug($slug) ?? abort(404);
        $custom = $document->isCustom();

        // Server-rendered title, description and canonical address for crawlers that do not run scripts.
        view()->share('og', $meta->forPage($document->title, LegalDefaults::description($slug)));

        return Inertia::render('legal/show', [
            'slug' => $slug,
            'title' => $document->title,
            // Filtered again at render time, so even a bad row written by hand never reaches a visitor.
            'html' => $sanitizer->sanitize($custom ? $document->content_html : LegalDefaults::html($slug)),
            'isDefault' => ! $custom,
            'updatedAt' => $custom ? $document->published_at?->toIso8601String() : null,
            'metaDescription' => LegalDefaults::description($slug),
        ]);
    }
}
