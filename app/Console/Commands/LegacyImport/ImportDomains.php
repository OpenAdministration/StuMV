<?php

namespace App\Console\Commands\LegacyImport;

use App\Ldap\Community;
use App\Ldap\Domain;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Description('Command description')]
#[Signature('legacy:import:domains')]
class ImportDomains extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $domains = DB::connection('opa00-legacy')
            ->table('domain')
            ->get();
        $realms = [];
        foreach ($domains as $domain) {
            $realms[$domain->realm_uid] ??= Community::findOrFailByUid($domain->realm_uid);
            $this->comment('Importing Domain '.$domain->name.' to Realm '.$domain->realm_uid.' ...');
            $d = Domain::make([
                'dc' => $domain->name,
            ]);
            $d->setDn('dc='.$domain->name.',ou=Domains,'.$realms[$domain->realm_uid]->getDn());
            $d->save();
        }

    }
}
