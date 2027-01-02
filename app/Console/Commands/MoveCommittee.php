<?php

namespace App\Console\Commands;

use App\Ldap\Committee;
use App\Ldap\Community;
use App\Ldap\Dn;
use App\Models\ActivityLog;
use App\Models\CommitteeWelcomeMessage;
use App\Models\GroupMembership;
use App\Models\RoleMembership;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description("Moves a committee (and all its descendants' roles, DB memberships and group relations) under another parent committee, or to the top level")]
#[Signature('app:move-committee
                {community : The short name of the community}
                {committee : The ou of the committee to move}
                {target-committee? : The ou of the destination parent committee; omit to move it to the top level}')]
class MoveCommittee extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $community = Community::findByUid($this->argument('community'));

        if ($community === null) {
            $this->error('Unknown community: '.$this->argument('community'));

            return self::FAILURE;
        }

        $committee = Committee::findByName($this->argument('community'), $this->argument('committee'));

        if ($committee === null) {
            $this->error('Unknown committee: '.$this->argument('committee'));

            return self::FAILURE;
        }

        $targetArg = $this->argument('target-committee');

        if ($targetArg !== null) {
            $targetCommittee = Committee::findByName($this->argument('community'), $targetArg);

            if ($targetCommittee === null) {
                $this->error('Unknown target committee: '.$targetArg);

                return self::FAILURE;
            }

            $newParentDn = Dn::of($targetCommittee);

            if ($newParentDn === Dn::of($committee) || str_ends_with($newParentDn, ','.Dn::of($committee))) {
                $this->error('Cannot move a committee into itself or one of its own descendants.');

                return self::FAILURE;
            }
        } else {
            $newParentDn = Committee::dnRoot($this->argument('community'));
        }

        if ($newParentDn === $committee->getParentDn()) {
            $this->error('The committee is already directly under that parent.');

            return self::FAILURE;
        }

        $oldCommitteeDn = Dn::of($committee);

        // Gather every role under this committee and its descendants before
        // moving anything - their DNs (and the committee_dn on their DB
        // memberships) all shift once the top entry relocates, since a
        // descendant's DN is always its own RDN chain plus the parent's DN.
        $affectedCommittees = collect([$committee])->concat($committee->descendants()->get());

        $roleUpdates = [];
        foreach ($affectedCommittees as $affectedCommittee) {
            foreach ($affectedCommittee->roles()->get() as $role) {
                $roleUpdates[] = [
                    'role_cn' => $role->getFirstAttribute('cn'),
                    'old_committee_dn' => Dn::of($affectedCommittee),
                    'old_role_dn' => Dn::of($role),
                ];
            }
        }

        // before the move changes the loaded committee's DN
        $oldAffectedDns = $affectedCommittees->map(fn (Committee $affected): string => Dn::of($affected))->all();

        $this->comment('> '.$oldCommitteeDn);
        $this->comment('  |-> moving to '.$newParentDn);

        // Relocates the whole subtree in one LDAP operation - descendant
        // entries keep their relative position; only their effective DN
        // (computed from the new parent) changes.
        $committee->move($newParentDn);

        $newCommitteeDn = Dn::of($committee);

        $updatedMemberships = 0;
        $updatedGroupRelations = 0;

        foreach ($roleUpdates as $update) {
            $newRoleCommitteeDn = $this->relocateDn($update['old_committee_dn'], $oldCommitteeDn, $newCommitteeDn);
            $newRoleDn = $this->relocateDn($update['old_role_dn'], $oldCommitteeDn, $newCommitteeDn);

            $updatedMemberships += RoleMembership::where('committee_dn', $update['old_committee_dn'])
                ->where('role_cn', $update['role_cn'])
                ->update(['committee_dn' => $newRoleCommitteeDn]);

            $updatedGroupRelations += GroupMembership::where('role_dn', $update['old_role_dn'])
                ->update(['role_dn' => $newRoleDn]);
        }

        foreach ($oldAffectedDns as $oldDn) {
            $updatedGroupRelations += GroupMembership::where('role_dn', GroupMembership::wildcardDn($oldDn))
                ->update(['role_dn' => GroupMembership::wildcardDn($this->relocateDn($oldDn, $oldCommitteeDn, $newCommitteeDn))]);
            CommitteeWelcomeMessage::where('committee_dn', $oldDn)
                ->update(['committee_dn' => $this->relocateDn($oldDn, $oldCommitteeDn, $newCommitteeDn)]);
        }

        // the committee's own DN covers everything below it
        $updatedLogs = ActivityLog::relocateDn($oldCommitteeDn, $newCommitteeDn);

        $this->comment("  |-> updated $updatedMemberships role membership(s)");
        $this->comment("  |-> updated $updatedGroupRelations group relation(s)");
        $this->comment("  |-> updated $updatedLogs activity log entry(s)");

        return self::SUCCESS;
    }

    /**
     * Rewrites a DN that lives under the moved committee's OLD dn so it
     * points at the equivalent location under its NEW dn, by swapping the
     * trailing part of the DN that belongs to the moved committee itself.
     */
    private function relocateDn(string $dn, string $oldCommitteeDn, string $newCommitteeDn): string
    {
        if ($dn === $oldCommitteeDn) {
            return $newCommitteeDn;
        }

        return substr($dn, 0, -strlen(','.$oldCommitteeDn)).','.$newCommitteeDn;
    }
}
