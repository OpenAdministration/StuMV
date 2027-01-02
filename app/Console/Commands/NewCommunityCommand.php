<?php

namespace App\Console\Commands;

use App\Ldap\Community;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Command description')]
#[Signature('community:new {uid}')]
class NewCommunityCommand extends Command
{
    public function handle(): void
    {
        $community = Community::make([
            'ou' => $this->argument('uid'),
        ]);
        $community->setDn("ou={$this->argument('uid')},".Community::rootDn());
        $community->generateSkeleton();
    }
}
