<?php

namespace App\Http\Controllers;

use App\Ldap\Community;
use App\Models\RealmBranding;
use App\Support\RichText;
use App\Support\TermsOfUse;
use Illuminate\Contracts\View\View;

class ShowTermsController extends Controller
{
    public function __invoke(Community $realm): View
    {
        $version = TermsOfUse::current($realm->getShortCode());
        abort_if($version === null, 404);

        $content = RichText::withHeadingAnchors($version->content);

        return view('terms', [
            'branding' => RealmBranding::forRealm($realm->getShortCode()),
            'content' => $content['html'],
            'headings' => $content['headings'],
            'publishedAt' => $version->created_at,
        ]);
    }
}
