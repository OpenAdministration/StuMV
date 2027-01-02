# OIDC-Clients

Über OIDC-Clients bindest du Anwendungen an, die den Login an StuMV abgeben sollen – z. B. ein Wiki, eine Cloud, ein Ticketsystem oder das StuFiS. Mitglieder melden sich dort dann mit ihrem StuMV-Konto an (siehe [Bei anderen Diensten anmelden](/user/mitglieder/andere-dienste)). StuMV verwendet dafür die Standards **OpenID Connect** und **OAuth 2.0**.

![Liste der OIDC-Clients](/screenshots/oidc-clients.png)

## Client registrieren

1. Öffne **Einstellungen → OIDC-Clients** und klicke auf **Neuer Client**.
2. Fülle die Reiter aus (Details unten).
3. Speichere.
4. Kopiere die angezeigte **Client-ID** und das **Client-Secret** und trage sie in der Anwendung ein.

![Formular zum Registrieren eines OIDC-Clients](/screenshots/new-oidc-client.png)

::: danger Secret sofort sichern
Das Client-Secret wird **nur einmal** angezeigt. Geht es verloren, kannst du beim Bearbeiten ein neues erzeugen (**Secret neu generieren**) – die Anwendung muss dann umgestellt werden.
:::

### Allgemein

| Feld | Bedeutung |
| --- | --- |
| **Name** | wird Mitgliedern auf der Seite *Informationsweitergabe* angezeigt |
| **Beschreibung** | optional, ebenfalls auf dieser Seite sichtbar |
| **Berechtigungen** | welche Daten die Anwendung abfragen darf: OpenID, Profil, E-Mail-Adresse, Telefonnummer, Adresse, Gruppen |
| **Um Erlaubnis fragen** | Standardmäßig aktiv: Mitglieder müssen die Weitergabe bestätigen. Deaktiviert werden sie ohne Rückfrage angemeldet – sinnvoll für eigene, vertrauenswürdige Dienste. |
| **Logo** | kann nach dem Registrieren beim Bearbeiten hinzugefügt werden (SVG, PNG, JPEG oder WebP) |

::: tip Nur so viele Daten wie nötig
Gib einer Anwendung nur die Berechtigungen, die sie wirklich braucht. Die Freigabe **Gruppen** ist nötig, wenn die Anwendung Rechte aus den [Rechtegruppen](./rechtegruppen) ableiten soll.
:::

### URIs

| Feld | Bedeutung |
| --- | --- |
| **Redirect-URIs** | Eine URL pro Zeile. Nach dem Login wird nur zu einer dieser Adressen zurückgeleitet. Sie müssen exakt übereinstimmen – Wildcards (`*`) sind nicht erlaubt. Die richtige Adresse steht in der Dokumentation der Anwendung. |
| **Post-Logout-Redirect-URIs** | Optional, eine pro Zeile. Wohin die Anwendung nach dem Abmelden zurückleiten darf. Ein abschließendes `*` steht für einen beliebigen Rest, z. B. `https://wiki.example.org/*`. |
| **Back-Channel-Logout-URL** | Optional. Meldet sich jemand bei StuMV ab, schickt StuMV eine Benachrichtigung an diese Adresse, damit die Anwendung die Sitzung ebenfalls beendet. |

### Sicherheit

**Client-Authentifizierung deaktivieren** registriert die Anwendung als *öffentlichen Client* ohne Secret. Das ist nur für Anwendungen gedacht, die kein Secret geheim halten können (z. B. Zammad). Sie müssen stattdessen PKCE (S256) verwenden.

### Dienstanbieter

Optional: Betreiber des Dienstes sowie Links zu **Impressum**, **Nutzungsbedingungen** und **Datenschutzerklärung**. Sie werden Mitgliedern auf der Seite *Informationsweitergabe* angezeigt.

## Angaben für die Anwendung

Die meisten Anwendungen brauchen nur die *Discovery-URL*, die Client-ID und das Secret. Die Discovery-URL deiner Studierendenschaft lautet:

```
https://<stumv-adresse>/<kürzel>/.well-known/openid-configuration
```

Daraus liest die Anwendung alle weiteren Adressen selbst aus.

::: info Nur für die eigene Studierendenschaft
Ein OIDC-Client gehört zu genau einer Studierendenschaft. Nur deren Mitglieder können sich über ihn anmelden.
:::

### Einstellungen

| Einstellung in der Anwendung | Wert |
| --- | --- |
| **Discovery-URL** | siehe oben |
| **Issuer** | `https://<stumv-adresse>/<kürzel>` |
| **Client-ID**, **Client-Secret** | aus der Registrierung |
| **Scopes** | `openid` und die Berechtigungen des Clients, z. B. `openid profile email groups`. Fordert die Anwendung eine Berechtigung an, die der Client nicht hat, schlägt die Anmeldung fehl. |
| **Flow** | Authorization Code (`response_type=code`) |
| **Client-Authentifizierung** | `client_secret_post` (Secret im Formular-Body). `client_secret_basic` funktioniert nur, wenn der Webserver den `Authorization`-Header an PHP weiterreicht. |
| **PKCE** | `S256` empfohlen, für öffentliche Clients Pflicht. `plain` wird abgelehnt. |
| **Signatur** | `RS256`, Schlüssel unter der JWKS-Adresse |
| **Kennung der Person** | `sub`. Sie bleibt gleich, auch wenn sich Name, E-Mail-Adresse oder Anmeldename ändern. |
| **Anzeigename** | `name` oder `preferred_username` |
| **E-Mail** | `email` |
| **Gruppen** | `groups` |

### Endpunkte

Nur nötig, wenn die Anwendung keine Discovery-URL kennt. Alle Adressen beginnen mit `https://<stumv-adresse>/<kürzel>`:

| Endpunkt | Pfad |
| --- | --- |
| Autorisierung | `/oauth/authorize` |
| Token | `/oauth/token` |
| Benutzerinformationen | `/oauth/userinfo` (GET oder POST) |
| Schlüssel (JWKS) | `/oauth/jwks` |
| Abmeldung | `/oauth/end-session` |
| Token-Prüfung (Introspection) | `/oauth/introspect` |
| Token-Widerruf | `/oauth/revoke` |

Token-Prüfung und Token-Widerruf wirken nur auf Tokens, die an die anfragende Anwendung selbst ausgestellt wurden.

### Claims

Welche Angaben zur Person die Anwendung erhält, hängt von den Berechtigungen ab. Die Claims stehen im ID-Token und in der Antwort der Benutzerinformationen. Ist eine Angabe nicht hinterlegt, fehlt der Claim.

| Berechtigung (Scope) | Claim | Inhalt |
| --- | --- | --- |
| OpenID (`openid`) | `sub` | dauerhafte, eindeutige Kennung des Kontos |
| Profil (`profile`) | `name` | vollständiger Name |
| | `given_name` | Vorname |
| | `family_name` | Nachname |
| | `preferred_username` | Anmeldename |
| | `picture` | Adresse des Profilbilds |
| E-Mail-Adresse (`email`) | `email` | E-Mail-Adresse |
| | `email_verified` | `true`, wenn die Adresse bestätigt ist |
| Telefonnummer (`phone`) | `phone_number` | Telefonnummer |
| Adresse (`address`) | `address` | Objekt mit `street_address`, `postal_code` und `locality` |
| Gruppen (`groups`) | `groups` | Liste der [Rechtegruppen](./rechtegruppen), in denen die Person Mitglied ist, mit ihrem Gruppennamen (`cn`), z. B. `["stufis", "ref-finanzen"]` |

Ein Beispiel für die Benutzerinformationen mit `openid profile email groups`:

```json
{
  "sub": "3f2b8c1e-5a7d-4e9f-9c3b-2d1a6e8f7b40",
  "name": "Lena Haushalt",
  "given_name": "Lena",
  "family_name": "Haushalt",
  "preferred_username": "lhaushalt",
  "email": "lena.haushalt@example.org",
  "email_verified": true,
  "groups": ["stufis", "ref-finanzen", "ref-finanzen-hv"]
}
```

Das ID-Token enthält außerdem:

| Claim | Inhalt |
| --- | --- |
| `iss` | Issuer, siehe oben |
| `aud` | Client-ID |
| `iat`, `exp` | Ausstellung und Ablauf (eine Stunde) |
| `nonce` | der Wert aus der Anfrage, falls die Anwendung einen sendet |
| `auth_time` | Zeitpunkt der Anmeldung bei StuMV |
| `amr` | Anmeldeverfahren: `["pwd"]` mit Passwort, `["pwd", "otp"]` mit zweitem Faktor. Fehlt bei Anmeldung über einen [externen Identity Provider](./identity-provider). |
| `sid` | Kennung der Sitzung, bleibt beim Refresh gleich und kommt beim Back-Channel-Logout wieder |

### Laufzeiten und erneute Anmeldung

- Access-Token und ID-Token gelten eine Stunde, das Refresh-Token 30 Tage. Ein Refresh-Token gibt es bei jeder Anmeldung, ohne eigenen Scope.
- Mit `prompt=login` oder `max_age` kann die Anwendung eine neue Anmeldung erzwingen, mit `prompt=none` prüfen, ob noch eine Sitzung besteht.
- Bei `prompt=none` zeigt StuMV nie eine Seite an. Fehlt die Sitzung oder ist sie zu alt, kommt `login_required` zurück. Müsste die Person erst etwas tun (E-Mail bestätigen, Nutzungsbedingungen annehmen, zweiten Faktor einrichten), kommt `interaction_required`.

### Abmelden

Die Anwendung leitet zur Abmeldung auf `/oauth/end-session` weiter, mit `id_token_hint` (oder `client_id`), `post_logout_redirect_uri` und optional `state`. Die Rücksprungadresse muss unter **Post-Logout-Redirect-URIs** eingetragen sein. Ein `*` ist dort nur ganz am Ende nach einem Pfad erlaubt, z. B. `https://wiki.example.org/*`. Andernfalls landet die Person auf der Anmeldeseite von StuMV.

Ohne `id_token_hint` oder mit einem ID-Token, das nicht zur angemeldeten Person passt, fragt StuMV erst nach, ob sie sich wirklich abmelden will. Schickt die Anwendung `client_id` und `id_token_hint` zusammen, müssen beide denselben Client nennen.

Ist eine **Back-Channel-Logout-URL** eingetragen, schickt StuMV beim Abmelden ein signiertes `logout_token` (Header `typ: logout+jwt`, gültig zwei Minuten) dorthin. Sein Claim `sid` gibt an, welche Sitzung die Anwendung beenden soll.

## Client widerrufen oder löschen

- **Widerrufen** sperrt den Client sofort. Das kann nicht rückgängig gemacht werden.
- **Löschen** entfernt ihn vollständig.
