<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['realm_terms_version_id', 'realm', 'username'])]
#[Table(name: 'terms_acceptances')]
class TermsAcceptance extends Model
{
    public const null UPDATED_AT = null;
}
