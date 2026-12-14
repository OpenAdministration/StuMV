# Risiken und technische Schulden

Sortiert nach geschätzter Bedeutung.

## Risiken

| # | Risiko | Auswirkung | Maßnahme / Stand |
| :-: | --- | --- | --- |
| R1 | **Abhängigkeit von Flux Pro** (kommerziell) | Ohne gültige Lizenz keine Installation und keine CI | Lizenz zentral verwalten; Komponenten nicht unnötig an Pro-Funktionen binden |
| R2 | **Kopplung an die OpenLDAP-Konfiguration** (`dynlist` für `memberOf`, Zugriffsregeln, `ppolicy`) | Abweichende Server-Konfigurationen führen zu fehlenden Rechten oder fehlgeschlagenen Schreibzugriffen | Referenzkonfiguration in `docker/openldap/config.ldif`, Tests gegen dieses Image, Anleitung im [Administrationshandbuch](/admin/openldap) |
| R3 | **Konsistenz zwischen Datenbank und LDAP** (z. B. beim Umbenennen oder Verschieben von Rollen und Gremien, deren DNs in der Datenbank stehen) | Verwaiste Mitgliedschaften oder Zuordnungen | eigene Befehle für Umbenennen und Verschieben (`app:rename-role`, `app:move-committee`, `app:move-role-to-committee`) |
| R4 | **`Community::adminsGroup()` ist nicht nullable**, eine unvollständige Studierendenschaft (fehlende `cn=admins`) führt zu einem `TypeError` | Die Liste der Studierendenschaften bricht ab | robuster machen oder Grundstruktur beim Laden prüfen |
| R5 | **Der Login verrät Konten mit Zwei-Faktor-Anmeldung.** Das `otp`-Overlay nimmt bei solchen Konten nur Passwort und Code zusammen an, deshalb folgt die Code-Seite vor jeder Passwortprüfung. | Wer einen Benutzernamen eingibt, sieht ohne Passwort, ob das Konto existiert und 2FA nutzt. Das Rate-Limit zählt pro Benutzername und bremst ein Durchprobieren vieler Namen nicht. | bewusst hingenommen, Benutzernamen gelten als nicht geheim. Abhilfe wäre ein einziges Formular mit optionalem Code-Feld und einheitlicher Fehlermeldung. |

## Technische Schulden

| # | Schuld | Folge | Vorschlag |
| :-: | --- | --- | --- |
| T1 | **Tests und Entwicklungsstack teilen sich das LDAP** (Port 13389). Globale Tests leeren z. B. die Mitglieder der Demo-Rollen; `TestLdap::makeUser($uid)` löscht ein gleichnamiges vorhandenes Konto. | Die Demo-Daten im Dev-Stack sind nach Testläufen beschädigt. | eigener LDAP-Container für Tests (wie in der CI) |
| T2 | **PHPStan auf Level 8** (Level 9 meldet derzeit 517 weitere Fehler, überwiegend `mixed` aus Konfiguration, Requests und LDAP-Attributen) | Typfehler bei `mixed`-Werten bleiben unentdeckt | Level schrittweise anheben, Fehler an der Ursache beheben |
