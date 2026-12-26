<?php

namespace App\Support\Accounts;

/** Rules for new usernames, strict enough for services like Samba, Mattermost and Unix accounts. */
final class Username
{
    /** Unix system accounts and privileged groups, role addresses (RFC 2142) and names of StuMV's own entries. */
    public const string RESERVED = 'root,daemon,bin,sys,sync,games,man,lp,mail,news,uucp,proxy,www-data,backup,list,irc,gnats,nobody,nogroup,'
        .'systemd-network,systemd-resolve,systemd-timesync,messagebus,syslog,sshd,ntp,postfix,dovecot,mysql,postgres,redis,nginx,apache,http,ftp,git,'
        .'ldap,openldap,nslcd,nscd,polkitd,operator,shadow,'
        .'sudo,wheel,adm,admin,administrator,staff,users,docker,lxd,kvm,disk,tty,kmem,dialout,cdrom,floppy,audio,video,plugdev,netdev,input,render,utmp,tape,ssl-cert,crontab,'
        .'postmaster,hostmaster,webmaster,abuse,security,noreply,no-reply,support,info,mailer-daemon,'
        .'moderators,admins,stumv,api,guest';

    public const array RULES = ['required', 'string', 'min:3', 'max:20', 'regex:/^[a-z](?:[a-z0-9]|[._-](?=[a-z0-9]))*\z/', 'not_in:'.self::RESERVED];

    public const array MESSAGES = ['regex' => 'validation.username', 'not_in' => 'validation.username_reserved'];
}
