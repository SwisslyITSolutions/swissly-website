// Website-Check — DE-Dictionary + geteilte Typen/Konstanten.
// KONTRAKT: CHECK_IDS/CHECK_CATEGORY muessen swy_check_catalog() in
// public/check-lib.php exakt spiegeln (IDs UND Reihenfolge).
// Der PHP-Handler liefert nur {id, status, value} — ALLE sichtbaren Texte
// stehen hier (DE) bzw. in src/data/en/websiteCheck.ts (EN).

export const CHECK_IDS = [
  'https_redirect',
  'hsts',
  'x_content_type_options',
  'clickjacking',
  'referrer_policy',
  'title',
  'meta_description',
  'h1',
  'img_alt',
  'og_tags',
  'robots_sitemap',
  'viewport',
  'favicon',
  'lang_attr',
  'compression',
  'ttfb',
  'html_size',
  'impressum',
  'datenschutz',
] as const;

export type CheckId = (typeof CHECK_IDS)[number];
export type CategoryId = 'security' | 'seo' | 'technik' | 'mobile' | 'recht';
export type CheckStatus = 'ok' | 'warn' | 'fail';

export const CATEGORY_ORDER: CategoryId[] = ['security', 'seo', 'technik', 'mobile', 'recht'];

export const CHECK_CATEGORY: Record<CheckId, CategoryId> = {
  https_redirect: 'security',
  hsts: 'security',
  x_content_type_options: 'security',
  clickjacking: 'security',
  referrer_policy: 'security',
  title: 'seo',
  meta_description: 'seo',
  h1: 'seo',
  img_alt: 'seo',
  og_tags: 'seo',
  robots_sitemap: 'seo',
  viewport: 'mobile',
  favicon: 'technik',
  lang_attr: 'technik',
  compression: 'technik',
  ttfb: 'technik',
  html_size: 'technik',
  impressum: 'recht',
  datenschutz: 'recht',
};

export interface CheckCopy {
  label: string;
  ok: string;
  warn: string;
  fail: string;
  recommendation: string;
}

export interface ScoreBandCopy {
  title: string;
  text: string;
}

export interface WebsiteCheckDict {
  categories: Record<CategoryId, string>;
  checks: Record<CheckId, CheckCopy>;
  errors: Record<string, string>;
  bands: Record<'good' | 'mid' | 'low', ScoreBandCopy>;
  ui: Record<string, string>;
}

/** Ersetzt {key} durch value[key]; Arrays werden mit ', ' verbunden. */
export function fillTemplate(text: string, value: Record<string, unknown>): string {
  return text.replace(/\{(\w+)\}/g, (_, key: string) => {
    const v = value?.[key];
    if (v === undefined || v === null) return '';
    return Array.isArray(v) ? v.join(', ') : String(v);
  });
}

export const websiteCheckDe: WebsiteCheckDict = {
  categories: {
    security: 'Sicherheit',
    seo: 'SEO & Sichtbarkeit',
    technik: 'Technik & Performance',
    mobile: 'Mobile',
    recht: 'Recht (Schweiz)',
  },
  checks: {
    https_redirect: {
      label: 'HTTPS-Verschlüsselung',
      ok: 'Ihre Website erzwingt die verschlüsselte Verbindung.',
      warn: 'HTTPS ist aktiv, aber die unverschlüsselte Version leitet nicht weiter.',
      fail: 'Ihre Website ist ohne Verschlüsselung erreichbar.',
      recommendation:
        'Richten Sie eine automatische Umleitung auf https:// ein — Browser markieren unverschlüsselte Seiten als «Nicht sicher», und Google stuft sie ab.',
    },
    hsts: {
      label: 'HSTS-Sicherheitsheader',
      ok: 'Browser werden angewiesen, nur verschlüsselt zu verbinden.',
      warn: 'HSTS ist unvollständig konfiguriert.',
      fail: 'Der HSTS-Header fehlt.',
      recommendation:
        'Mit dem Strict-Transport-Security-Header verbinden Browser Ihre Seite nur noch verschlüsselt — ein kleiner Eintrag mit grosser Schutzwirkung.',
    },
    x_content_type_options: {
      label: 'Content-Type-Schutz',
      ok: 'Browser können Dateitypen nicht umdeuten (nosniff aktiv).',
      warn: 'Der Content-Type-Schutz ist unvollständig.',
      fail: 'Der Schutz gegen Content-Type-Sniffing fehlt.',
      recommendation:
        'Der Header X-Content-Type-Options: nosniff verhindert, dass Browser Dateien falsch interpretieren — eine Standard-Absicherung, die hier fehlt.',
    },
    clickjacking: {
      label: 'Clickjacking-Schutz',
      ok: 'Ihre Seite kann nicht unsichtbar in fremde Seiten eingebettet werden.',
      warn: 'Der Einbettungsschutz ist unvollständig.',
      fail: 'Ihre Seite kann in fremde Seiten eingebettet werden (Clickjacking).',
      recommendation:
        'Mit X-Frame-Options oder einer Content-Security-Policy verhindern Sie, dass Betrüger Ihre Seite in täuschende Overlays einbetten.',
    },
    referrer_policy: {
      label: 'Referrer-Policy',
      ok: 'Weitergabe von Besucherdaten an Drittseiten ist geregelt.',
      warn: 'Die Referrer-Policy ist unvollständig.',
      fail: 'Es ist nicht geregelt, welche Daten beim Klick auf Links an Dritte gehen.',
      recommendation:
        'Eine Referrer-Policy legt fest, wie viel über Ihre Besucher an verlinkte Seiten weitergegeben wird — datenschutzfreundlich und schnell eingerichtet.',
    },
    title: {
      label: 'Seitentitel',
      ok: 'Der Seitentitel ist vorhanden und hat eine gute Länge ({len} Zeichen).',
      warn: 'Der Seitentitel hat keine ideale Länge ({len} Zeichen).',
      fail: 'Der Seitentitel fehlt.',
      recommendation:
        'Der Titel ist die Überschrift Ihres Google-Eintrags: 10–60 Zeichen, mit Ihrem Angebot und Ihrer Region — er entscheidet mit, wer klickt.',
    },
    meta_description: {
      label: 'Meta-Beschreibung',
      ok: 'Die Beschreibung für Suchmaschinen ist vorhanden ({len} Zeichen).',
      warn: 'Die Beschreibung hat keine ideale Länge ({len} Zeichen).',
      fail: 'Die Beschreibung für Suchmaschinen fehlt.',
      recommendation:
        'Die Meta-Beschreibung ist Ihr Werbetext im Google-Ergebnis (50–160 Zeichen). Ohne sie zeigt Google zufällige Textfetzen Ihrer Seite.',
    },
    h1: {
      label: 'Hauptüberschrift (H1)',
      ok: 'Die Seite hat genau eine Hauptüberschrift.',
      warn: 'Die Seite hat {count} Hauptüberschriften statt einer.',
      fail: 'Die Hauptüberschrift (H1) fehlt.',
      recommendation:
        'Genau eine H1 pro Seite hilft Google und Ihren Besuchern zu verstehen, worum es geht — sie sollte Ihr wichtigstes Angebot benennen.',
    },
    img_alt: {
      label: 'Bild-Alternativtexte',
      ok: 'Alle Bilder haben Alternativtexte.',
      warn: 'Bei {missing} von {total} Bildern fehlt der Alternativtext.',
      fail: 'Bei {missing} von {total} Bildern fehlt der Alternativtext.',
      recommendation:
        'Alternativtexte machen Bilder für Google auffindbar (Bildersuche!) und Ihre Seite für Menschen mit Sehbehinderung zugänglich.',
    },
    og_tags: {
      label: 'Social-Media-Vorschau',
      ok: 'Beim Teilen auf WhatsApp/LinkedIn erscheint eine saubere Vorschau.',
      warn: 'Die Social-Media-Vorschau ist unvollständig (fehlt: {missing}).',
      fail: 'Beim Teilen Ihrer Seite erscheint keine Vorschau mit Bild und Titel.',
      recommendation:
        'Mit Open-Graph-Tags sieht Ihr Link auf WhatsApp, LinkedIn & Co. professionell aus — mit Bild, Titel und Beschreibung statt nacktem Link.',
    },
    robots_sitemap: {
      label: 'robots.txt & Sitemap',
      ok: 'Suchmaschinen finden Wegweiser und Inhaltsverzeichnis Ihrer Website.',
      warn: 'Die robots.txt existiert, verweist aber auf keine Sitemap.',
      fail: 'Die robots.txt fehlt oder ist nicht erreichbar.',
      recommendation:
        'robots.txt und Sitemap sind das Inhaltsverzeichnis für Google — ohne sie werden neue Seiten langsamer oder gar nicht gefunden.',
    },
    viewport: {
      label: 'Mobile Darstellung',
      ok: 'Die Seite ist für Smartphones konfiguriert.',
      warn: 'Die Mobile-Konfiguration ist unvollständig.',
      fail: 'Die Seite ist nicht für Smartphones konfiguriert.',
      recommendation:
        'Ohne Viewport-Angabe quetschen Smartphones Ihre Seite auf Desktop-Breite — über die Hälfte Ihrer Besucher kommt aber mobil. Google bewertet mobilfreundliche Seiten besser.',
    },
    favicon: {
      label: 'Favicon',
      ok: 'Ihr Logo erscheint im Browser-Tab.',
      warn: 'Es wurde kein Favicon gefunden.',
      fail: 'Es wurde kein Favicon gefunden.',
      recommendation:
        'Das kleine Symbol im Browser-Tab und in den Lesezeichen ist Ihr Wiedererkennungszeichen — ohne wirkt die Seite unfertig.',
    },
    lang_attr: {
      label: 'Sprachangabe',
      ok: 'Die Sprache der Seite ist technisch deklariert.',
      warn: 'Die Sprachangabe ist unvollständig.',
      fail: 'Die Sprache der Seite ist nicht deklariert.',
      recommendation:
        'Das lang-Attribut sagt Google und Vorlesesoftware, in welcher Sprache Ihre Seite ist — wichtig für Suchresultate in der richtigen Region.',
    },
    compression: {
      label: 'Komprimierung',
      ok: 'Ihre Seite wird komprimiert ausgeliefert ({encoding}).',
      warn: 'Die Komprimierung ist nicht optimal.',
      fail: 'Ihre Seite wird unkomprimiert ausgeliefert.',
      recommendation:
        'Mit gzip/Brotli-Komprimierung lädt Ihre Seite typischerweise 60–80 % schneller — meist nur eine Server-Einstellung.',
    },
    ttfb: {
      label: 'Antwortzeit',
      ok: 'Ihr Server antwortet schnell ({ms} ms).',
      warn: 'Ihr Server antwortet spürbar langsam ({ms} ms).',
      fail: 'Ihr Server antwortet sehr langsam ({ms} ms).',
      recommendation:
        'Jede Sekunde Ladezeit kostet Besucher. Häufige Ursachen: überlastetes Billig-Hosting oder fehlendes Caching — beides lösbar.',
    },
    html_size: {
      label: 'Seitengrösse',
      ok: 'Die Seite ist angenehm schlank ({kb} KB).',
      warn: 'Die Seite ist recht gross ({kb} KB).',
      fail: 'Die Seite ist sehr gross ({kb} KB).',
      recommendation:
        'Grosse Seiten laden langsam — besonders im Mobilfunknetz. Oft stecken unoptimierte Baukasten-Themes oder eingebettete Inhalte dahinter.',
    },
    impressum: {
      label: 'Impressum',
      ok: 'Ein Impressum ist verlinkt.',
      warn: 'Das Impressum ist schwer auffindbar.',
      fail: 'Es wurde kein Impressum-Link gefunden.',
      recommendation:
        'In der Schweiz ist ein Impressum für geschäftliche Websites Pflicht (UWG Art. 3) — fehlt es, drohen Abmahnungen und es wirkt unseriös.',
    },
    datenschutz: {
      label: 'Datenschutzerklärung',
      ok: 'Eine Datenschutzerklärung ist verlinkt.',
      warn: 'Die Datenschutzerklärung ist schwer auffindbar.',
      fail: 'Es wurde kein Link zur Datenschutzerklärung gefunden.',
      recommendation:
        'Das revidierte Schweizer Datenschutzgesetz (DSG) verlangt eine Datenschutzerklärung, sobald Sie Personendaten bearbeiten — praktisch jede Website tut das.',
    },
  },
  errors: {
    invalid_url: 'Das sieht nicht nach einer gültigen Website-Adresse aus. Beispiel: www.ihrefirma.ch',
    blocked_url: 'Diese Adresse können wir aus Sicherheitsgründen nicht prüfen.',
    dns_error: 'Diese Domain konnten wir nicht finden. Stimmt die Schreibweise?',
    unreachable: 'Die Website hat nicht geantwortet. Ist sie gerade offline?',
    timeout: 'Die Website hat zu lange nicht geantwortet. Versuchen Sie es gleich nochmals.',
    not_html: 'Unter dieser Adresse liegt keine Webseite (kein HTML).',
    rate_limited: 'Zu viele Checks in kurzer Zeit. Bitte warten Sie ein paar Minuten.',
    turnstile_failed: 'Der Spam-Schutz konnte nicht bestätigt werden. Bitte laden Sie die Seite neu.',
    server_error: 'Da ist etwas schiefgelaufen. Bitte versuchen Sie es später nochmals.',
    psi_unavailable: 'Der Google-Performance-Test ist momentan nicht verfügbar.',
    not_analyzed: 'Bitte starten Sie zuerst den Website-Check.',
    invalid_email: 'Bitte geben Sie eine gültige E-Mail-Adresse an.',
    invalid_action: 'Ungültige Anfrage.',
    method: 'Ungültige Anfrage.',
  },
  bands: {
    good: {
      title: 'Solide Basis',
      text: 'Ihre Website ist gut aufgestellt. Die verbleibenden Punkte holen das letzte Potenzial heraus.',
    },
    mid: {
      title: 'Gut, mit klaren Potenzialen',
      text: 'Das Fundament steht, aber Sie verschenken Sichtbarkeit und Vertrauen. Die Befunde unten zeigen, wo.',
    },
    low: {
      title: 'Deutlicher Handlungsbedarf',
      text: 'Ihre Website hält Sie aktuell zurück — bei Google, bei der Sicherheit oder auf dem Handy. Die gute Nachricht: alles unten ist lösbar.',
    },
  },
  ui: {
    urlLabel: 'Adresse Ihrer Website',
    urlPlaceholder: 'www.ihrefirma.ch',
    submit: 'Website prüfen',
    running: 'Wir prüfen Ihre Website …',
    progressOf: 'Prüfe',
    scoreOf: 'von 100 Punkten',
    resultFor: 'Ergebnis für',
    psiTitle: 'Google-Performance (mobil)',
    psiLoading: 'Google misst Ihre Ladezeit … das dauert bis zu 40 Sekunden.',
    psiScoreLabel: 'Performance-Score',
    psiLcp: 'Grösstes Element sichtbar (LCP)',
    psiCls: 'Layout-Stabilität (CLS)',
    psiInp: 'Reaktionszeit (INP)',
    reportTitle: 'Detaillierten Report per E-Mail erhalten',
    reportText:
      'Wir senden Ihnen die Auswertung mit allen Empfehlungen zu — und melden uns persönlich, falls Sie Fragen haben.',
    emailLabel: 'E-Mail',
    nameLabel: 'Name / Firma (optional)',
    reportSubmit: 'Report anfordern',
    reportSuccess: 'Danke! Der Report ist unterwegs in Ihr Postfach.',
    reportConsent: 'Mit dem Absenden stimmen Sie der Verarbeitung gemäss Datenschutzerklärung zu.',
    ctaTitle: 'Möchten Sie die Befunde besprechen?',
    ctaButton: 'Kostenloses Erstgespräch',
    retry: 'Nochmals versuchen',
    checkAnother: 'Weitere Website prüfen',
    disclaimer:
      'Automatisierte Analyse der Startseite. Ersetzt keine vollständige Prüfung und keine Rechtsberatung.',
  },
};
