<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines are used during authentication for various
    | messages that we need to display to the user. You are free to modify
    | these language lines according to your application's requirements.
    |
    */

    'failed' => 'Unbekannte Anmeldedaten. Falls du dich gerade erst registriert hast, bestätige zuerst deine E-Mail-Adresse – den Link haben wir dir dann noch einmal geschickt.',
    'password' => 'Das angegebene Passwort ist inkorrekt.',
    'two_factor_code' => 'Einmalcode',
    'two_factor_failed' => 'Passwort oder Einmalcode ist falsch.',
    'logout_confirmation' => 'Du bist angemeldet als :user. Möchtest du dich abmelden?',
    'throttle' => 'Zu viele Anmeldeversuche. Bitte versuche es in :seconds Sekunden nochmal.',
    'forgot_password_text' => 'Du hast dein Passwort vergessen? Das ist kein Problem! Teile uns einfach deine E-Mail-Adresse mit und wir senden dir einen Link zum Zurücksetzen des Passworts zu, mit dem du ein neues Passwort setzen kannst.',
    'verification_text' => 'Danke für deine Registrierung! Um dich zu verifizieren, nutze den unten stehenden Button. Du bekommst dann eine E-Mail mit einem Link zugesandt, um deine Identität zu bestätigen.',
    'verification_link_sent_text' => 'Ein neuer Verifizierungslink wurde an die E-Mail-Adresse gesendet, die du bei der Registrierung angegeben hast.',

    'verification_mail_subject' => 'E-Mail-Adresse bestätigen',
    'verification_mail_line_between_greeting_and_action' => 'Bitte klicke den Button, um deine E-Mail-Adresse zu bestätigen und deinen Account im StuMV freizuschalten.',
    'verification_mail_button_action' => 'E-Mail-Adresse bestätigen',
    'verification_mail_line_after_action' => 'Falls du im StuMV keinen Account erstellt hast, musst du nichts weiter tun.',

    'forgot_password' => 'Passwort vergessen?',
    'send_verification_email' => 'Verifizierungs-E-Mail senden',
    'log_in' => 'Anmelden',
    'or_log_in_with' => 'oder anmelden mit',
    'log_out' => 'Abmelden',
    'username_or_mail' => 'Anmeldename oder E-Mail',
    'reset_password' => 'Passwort zurücksetzen',
    'send_reset_link' => 'Link zum Zurücksetzen versenden',
    'sign_up_prompt' => 'Registrieren',
    'log_out_button' => 'Abmelden',
    'confirm_logout_title' => 'Abmeldung bestätigen',
    'pick_realm_label' => 'Studierendenschaft',
    'pick_realm_placeholder' => 'Studierendenschaft auswählen',
    'pick_realm_continue' => 'Weiter',

    'authorize_heading' => 'Informationsweitergabe',
    'authorize_access_notice' => 'Du bist dabei, auf folgenden Dienst zuzugreifen:',
    'authorize_permissions_notice' => 'Dieser Dienst kann auf folgende Informationen zugreifen:',
    'authorize_reject' => 'Ablehnen',
    'authorize_accept' => 'Zulassen',

    'scope_openid' => 'OpenID Connect',
    'scope_openid_detail' => 'Bestätigt deine Identität, damit dieser Dienst weiß, wer sich anmeldet',
    'scope_profile' => 'Profil-Informationen',
    'scope_profile_detail' => 'Dein Name, Benutzername und Profilbild',
    'scope_email' => 'E-Mail-Adresse',
    'scope_email_detail' => 'Deine E-Mail-Adresse und ob sie bestätigt wurde',
    'scope_phone' => 'Telefonnummer',
    'scope_phone_detail' => 'Deine Telefonnummer',
    'scope_address' => 'Adresse',
    'scope_address_detail' => 'Deine Straße, Postleitzahl und dein Ort',
    'scope_committees' => 'Gremien und Rollen',
    'scope_committees_detail' => 'Die Gremien und Rollen, die du in dieser Studierendenschaft innehast',
    'scope_groups' => 'Gruppen',
    'scope_groups_detail' => 'Die Gruppen, in denen du Mitglied bist',
    'scope_users' => 'Konten',
    'scope_users_detail' => 'Verzeichnisinformationen über Mitglieder dieser Studierendenschaft (Name, Benutzername und Studiengang)',

    'claim_name' => 'Name',
    'claim_given_name' => 'Vorname',
    'claim_family_name' => 'Nachname',
    'claim_preferred_username' => 'Benutzername',
    'claim_picture' => 'Profilbild',
    'claim_email' => 'E-Mail',
    'claim_email_verified_suffix' => 'bestätigt',
    'claim_phone_number' => 'Telefon',
    'claim_address' => 'Adresse',
    'claim_groups' => 'Gruppen',
    'session_outdated' => 'Deine Sitzung ist nicht mehr gültig. Bitte melde dich erneut an.',
    'failed_logins_since_last' => '{1} Es gab einen fehlgeschlagenen Anmeldeversuch seit deiner letzten Anmeldung.|[2,*] Es gab :count fehlgeschlagene Anmeldeversuche seit deiner letzten Anmeldung.',
];
