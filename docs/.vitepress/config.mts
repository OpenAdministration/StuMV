import { readFileSync } from 'node:fs'
import { defineConfig } from 'vitepress'
import { parseSpec, useSidebar } from 'vitepress-openapi'

// the directory API reference is generated from the spec the app serves
const apiSpec = parseSpec(readFileSync(new URL('../dev/api/openapi.yaml', import.meta.url), 'utf8'))
const apiSidebar = useSidebar({ spec: apiSpec, linkPrefix: '/dev/api/' })

export default defineConfig({
  lang: 'de-DE',
  title: 'StuMV',
  description: 'Dokumentation der Studentischen Mitgliederverwaltung',
  cleanUrls: true,
  lastUpdated: true,
  // the dev handbook lists the local container stack's URLs
  ignoreDeadLinks: 'localhostLinks',
  // developer docs, not part of the user manual
  srcExclude: ['screenshots/**'],
  head: [
    ['link', { rel: 'icon', href: '/favicon.ico', sizes: '32x32' }],
    ['link', { rel: 'icon', type: 'image/svg+xml', href: '/logo.svg' }],
    ['link', { rel: 'apple-touch-icon', href: '/apple-touch-icon.png' }],
  ],
  // vitepress-openapi's components need vitepress's client API during SSR
  vite: {
    ssr: { noExternal: ['vitepress-openapi'] },
    // pre-bundle mermaid as a whole, it pulls in CommonJS deps
    optimizeDeps: { include: ['mermaid'] },
  },
  // ```mermaid blocks become the theme's Mermaid component
  markdown: {
    config(md) {
      const fence = md.renderer.rules.fence!
      md.renderer.rules.fence = (tokens, idx, options, env, self) => {
        const token = tokens[idx]
        if (token.info.trim() !== 'mermaid') {
          return fence(tokens, idx, options, env, self)
        }

        return `<Mermaid id="mermaid-${idx}" graph="${encodeURIComponent(token.content)}" />`
      }
    },
  },

  themeConfig: {
    logo: '/logo.svg',

    nav: [
      { text: 'Benutzerhandbuch', link: '/user/einfuehrung/was-ist-stumv', activeMatch: '^/user/' },
      { text: 'Administrationshandbuch', link: '/admin/', activeMatch: '^/admin/' },
      { text: 'Entwicklerhandbuch', link: '/dev/', activeMatch: '^/dev/' },
    ],

    sidebar: {
      '/user/': [
        {
          text: 'Einführung',
          items: [
            { text: 'Was ist StuMV?', link: '/user/einfuehrung/was-ist-stumv' },
            { text: 'Grundbegriffe', link: '/user/einfuehrung/grundbegriffe' },
            { text: 'Zuständigkeiten & Rechte', link: '/user/einfuehrung/zustaendigkeiten' },
            { text: 'Die Oberfläche', link: '/user/einfuehrung/oberflaeche' },
          ],
        },
        {
          text: 'Für Mitglieder',
          items: [
            { text: 'Registrierung & Anmeldung', link: '/user/mitglieder/registrierung-und-anmeldung' },
            { text: 'Profil & Konto', link: '/user/mitglieder/profil' },
            { text: 'Mitgliedschaften & Bescheinigungen', link: '/user/mitglieder/mitgliedschaften' },
            { text: 'Bei anderen Diensten anmelden', link: '/user/mitglieder/andere-dienste' },
          ],
        },
        {
          text: 'Für Moderator:innen',
          items: [
            { text: 'Gremien', link: '/user/moderation/gremien' },
            { text: 'Rollen', link: '/user/moderation/rollen' },
            { text: 'Rollenmitgliedschaften', link: '/user/moderation/rollenmitgliedschaften' },
            { text: 'Moderator:innen', link: '/user/moderation/moderatorinnen' },
            { text: 'Hilfsmittel', link: '/user/moderation/hilfsmittel' },
          ],
        },
        {
          text: 'Für Administrator:innen',
          items: [
            { text: 'Einstellungen der Studierendenschaft', link: '/user/administration/einstellungen' },
            { text: 'Rechtegruppen', link: '/user/administration/rechtegruppen' },
            { text: 'Mailinglisten', link: '/user/administration/mailinglisten' },
            { text: 'Synchronisation', link: '/user/administration/synchronisation' },
            { text: 'OIDC-Clients', link: '/user/administration/oidc-clients' },
            { text: 'Identity Provider', link: '/user/administration/identity-provider' },
            { text: 'API-Clients', link: '/user/administration/api-clients' },
            { text: 'StuFiS anbinden', link: '/user/administration/stufis' },
            { text: 'Aktivitätsprotokoll', link: '/user/administration/aktivitaetsprotokoll' },
          ],
        },
        {
          text: 'Für Superadmins',
          items: [{ text: 'Superadmin', link: '/user/superadmin/' }],
        },
      ],
      '/admin/': [
        {
          text: 'Administrationshandbuch',
          items: [
            { text: 'Überblick', link: '/admin/' },
            { text: 'Installation auf Debian', link: '/admin/installation' },
            { text: 'OpenLDAP einrichten', link: '/admin/openldap' },
            { text: 'Konfiguration', link: '/admin/konfiguration' },
            { text: 'Ersteinrichtung', link: '/admin/ersteinrichtung' },
            { text: 'Wartung & Updates', link: '/admin/wartung' },
            { text: 'Upgrade von v1', link: '/admin/upgrade-v1' },
            { text: 'Fehlerbehebung', link: '/admin/fehlerbehebung' },
          ],
        },
      ],
      '/dev/': [
        {
          text: 'Einstieg',
          items: [
            { text: 'Überblick', link: '/dev/' },
            { text: 'Entwicklungsumgebung', link: '/dev/entwicklungsumgebung' },
            { text: 'Tests', link: '/dev/tests' },
            { text: 'Beitragen', link: '/dev/beitragen' },
          ],
        },
        {
          text: 'Architektur (arc42)',
          collapsed: false,
          items: [
            { text: 'Einführung und Ziele', link: '/dev/architektur/einfuehrung-und-ziele' },
            { text: 'Randbedingungen', link: '/dev/architektur/randbedingungen' },
            { text: 'Kontextabgrenzung', link: '/dev/architektur/kontextabgrenzung' },
            { text: 'Lösungsstrategie', link: '/dev/architektur/loesungsstrategie' },
            { text: 'Bausteinsicht', link: '/dev/architektur/bausteinsicht' },
            { text: 'Laufzeitsicht', link: '/dev/architektur/laufzeitsicht' },
            { text: 'Verteilungssicht', link: '/dev/architektur/verteilungssicht' },
            { text: 'Querschnittliche Konzepte', link: '/dev/architektur/querschnittliche-konzepte' },
            { text: 'Architekturentscheidungen', link: '/dev/architektur/architekturentscheidungen' },
            { text: 'Qualitätsanforderungen', link: '/dev/architektur/qualitaetsanforderungen' },
            { text: 'Risiken und technische Schulden', link: '/dev/architektur/risiken-und-technische-schulden' },
            { text: 'Glossar', link: '/dev/architektur/glossar' },
          ],
        },
        {
          text: 'Verzeichnis-API',
          items: [{ text: 'Überblick', link: '/dev/api/' }],
        },
        ...apiSidebar.generateSidebarGroups(),
      ],
    },

    search: {
      provider: 'local',
      options: {
        translations: {
          button: { buttonText: 'Suchen', buttonAriaLabel: 'Suchen' },
          modal: {
            noResultsText: 'Keine Ergebnisse für',
            resetButtonTitle: 'Suche zurücksetzen',
            footer: { selectText: 'auswählen', navigateText: 'navigieren', closeText: 'schließen' },
          },
        },
      },
    },

    socialLinks: [{ icon: 'github', link: 'https://github.com/OpenAdministration/StuMV' }],

    editLink: {
      pattern: 'https://github.com/OpenAdministration/StuMV/edit/main/docs/:path',
      text: 'Diese Seite auf GitHub bearbeiten',
    },

    outline: { label: 'Auf dieser Seite', level: [2, 3] },
    docFooter: { prev: 'Vorherige Seite', next: 'Nächste Seite' },
    lastUpdated: { text: 'Zuletzt aktualisiert' },
    returnToTopLabel: 'Nach oben',
    sidebarMenuLabel: 'Menü',
    darkModeSwitchLabel: 'Erscheinungsbild',
    lightModeSwitchTitle: 'Helles Design',
    darkModeSwitchTitle: 'Dunkles Design',
    notFound: {
      title: 'Seite nicht gefunden',
      quote: 'Diese Seite gibt es leider nicht.',
      linkText: 'Zur Startseite',
    },

    footer: {
      message: 'StuMV ist freie Software von Open Administration.',
    },
  },
})
