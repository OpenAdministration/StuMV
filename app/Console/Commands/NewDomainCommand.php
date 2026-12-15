<?php

namespace App\Console\Commands;

use App\Ldap\Domain;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Command description')]
#[Signature('community:domain:new {community-uid} {fqdn}')]
class NewDomainCommand extends Command
{
    public function handle(): void
    {
        $d = Domain::make([
            'dc' => $this->argument('fqdn'),
        ]);
        $d->setDn("dc={$this->argument('fqdn')},".Domain::dnRoot($this->argument('community-uid')));
        $d->save();
    }
}
