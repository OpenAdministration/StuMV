<?php

namespace App\Livewire\Tools;

use App\Ldap\Community;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ToolsDashboard extends Component
{
    #[Locked]
    public string $uid;

    public bool $unildapDataExists = false;

    public bool $inactiveCleanup = false;

    public function mount(Community $realm): void
    {
        $this->uid = $realm->getFirstAttribute('ou');
        $this->unildapDataExists = filled(config('ldap.connections.uni.base_dn'));
        $this->inactiveCleanup = config('accounts.inactive_after_days') !== null;
    }

    public function render(): Factory|View
    {
        return view('livewire.tools.tools-dashboard');
    }
}
