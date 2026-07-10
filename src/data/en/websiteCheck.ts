// Website-Check — EN dictionary. Shape MUST match websiteCheckDe (enforced via
// the WebsiteCheckDict type + tests/website-check-data.test.ts).
import type { WebsiteCheckDict } from '../websiteCheck';

export const websiteCheckEn: WebsiteCheckDict = {
  categories: {
    security: 'Security',
    seo: 'SEO & visibility',
    technik: 'Tech & performance',
    mobile: 'Mobile',
    recht: 'Legal (Switzerland)',
  },
  checks: {
    https_redirect: {
      label: 'HTTPS encryption',
      ok: 'Your website enforces the encrypted connection.',
      warn: 'HTTPS is active, but the unencrypted version does not redirect.',
      fail: 'Your website is reachable without encryption.',
      recommendation:
        'Set up an automatic redirect to https:// — browsers mark unencrypted pages as "Not secure", and Google ranks them lower.',
    },
    hsts: {
      label: 'HSTS security header',
      ok: 'Browsers are instructed to connect encrypted only.',
      warn: 'HSTS is configured incompletely.',
      fail: 'The HSTS header is missing.',
      recommendation:
        'With the Strict-Transport-Security header, browsers only ever connect to your site encrypted — a one-line setting with a big impact.',
    },
    x_content_type_options: {
      label: 'Content-type protection',
      ok: 'Browsers cannot reinterpret file types (nosniff active).',
      warn: 'Content-type protection is incomplete.',
      fail: 'Protection against content-type sniffing is missing.',
      recommendation:
        'The X-Content-Type-Options: nosniff header stops browsers from misinterpreting files — a standard hardening measure that is missing here.',
    },
    clickjacking: {
      label: 'Clickjacking protection',
      ok: 'Your page cannot be embedded invisibly into other sites.',
      warn: 'Embedding protection is incomplete.',
      fail: 'Your page can be embedded into other sites (clickjacking).',
      recommendation:
        'X-Frame-Options or a Content-Security-Policy prevents fraudsters from embedding your site in deceptive overlays.',
    },
    referrer_policy: {
      label: 'Referrer policy',
      ok: 'What visitor data is passed to third-party sites is regulated.',
      warn: 'The referrer policy is incomplete.',
      fail: 'It is not regulated what data is passed to third parties when clicking links.',
      recommendation:
        'A referrer policy defines how much information about your visitors is shared with linked sites — privacy-friendly and quickly configured.',
    },
    title: {
      label: 'Page title',
      ok: 'The page title is present and has a good length ({len} characters).',
      warn: 'The page title does not have an ideal length ({len} characters).',
      fail: 'The page title is missing.',
      recommendation:
        'The title is the headline of your Google listing: 10–60 characters, naming your offer and region — it decides who clicks.',
    },
    meta_description: {
      label: 'Meta description',
      ok: 'The search-engine description is present ({len} characters).',
      warn: 'The description does not have an ideal length ({len} characters).',
      fail: 'The search-engine description is missing.',
      recommendation:
        'The meta description is your ad copy in the Google result (50–160 characters). Without it, Google shows random text snippets from your page.',
    },
    h1: {
      label: 'Main heading (H1)',
      ok: 'The page has exactly one main heading.',
      warn: 'The page has {count} main headings instead of one.',
      fail: 'The main heading (H1) is missing.',
      recommendation:
        'Exactly one H1 per page helps Google and your visitors understand what it is about — it should name your key offer.',
    },
    img_alt: {
      label: 'Image alt texts',
      ok: 'All images have alternative texts.',
      warn: '{missing} of {total} images are missing alt text.',
      fail: '{missing} of {total} images are missing alt text.',
      recommendation:
        'Alt texts make images findable for Google (image search!) and your site accessible to people with visual impairments.',
    },
    og_tags: {
      label: 'Social media preview',
      ok: 'Sharing on WhatsApp/LinkedIn shows a clean preview.',
      warn: 'The social media preview is incomplete (missing: {missing}).',
      fail: 'Sharing your page shows no preview with image and title.',
      recommendation:
        'With Open Graph tags your link looks professional on WhatsApp, LinkedIn & co. — image, title and description instead of a bare link.',
    },
    robots_sitemap: {
      label: 'robots.txt & sitemap',
      ok: 'Search engines find signposts and a table of contents for your site.',
      warn: 'robots.txt exists but references no sitemap.',
      fail: 'robots.txt is missing or unreachable.',
      recommendation:
        'robots.txt and a sitemap are the table of contents for Google — without them, new pages get found late or not at all.',
    },
    viewport: {
      label: 'Mobile rendering',
      ok: 'The page is configured for smartphones.',
      warn: 'The mobile configuration is incomplete.',
      fail: 'The page is not configured for smartphones.',
      recommendation:
        'Without a viewport declaration, phones squeeze your page to desktop width — yet more than half of your visitors are mobile. Google ranks mobile-friendly pages higher.',
    },
    favicon: {
      label: 'Favicon',
      ok: 'Your logo appears in the browser tab.',
      warn: 'No favicon was found.',
      fail: 'No favicon was found.',
      recommendation:
        'The small icon in the browser tab and bookmarks is your recognition mark — without it the site looks unfinished.',
    },
    lang_attr: {
      label: 'Language attribute',
      ok: 'The page language is technically declared.',
      warn: 'The language declaration is incomplete.',
      fail: 'The page language is not declared.',
      recommendation:
        'The lang attribute tells Google and screen readers what language your page is in — important for search results in the right region.',
    },
    compression: {
      label: 'Compression',
      ok: 'Your page is delivered compressed ({encoding}).',
      warn: 'Compression is not optimal.',
      fail: 'Your page is delivered uncompressed.',
      recommendation:
        'With gzip/Brotli compression your page typically loads 60–80% faster — usually just a server setting.',
    },
    ttfb: {
      label: 'Response time',
      ok: 'Your server responds quickly ({ms} ms).',
      warn: 'Your server responds noticeably slowly ({ms} ms).',
      fail: 'Your server responds very slowly ({ms} ms).',
      recommendation:
        'Every second of loading time costs visitors. Common causes: overloaded budget hosting or missing caching — both fixable.',
    },
    html_size: {
      label: 'Page size',
      ok: 'The page is pleasantly lean ({kb} KB).',
      warn: 'The page is quite large ({kb} KB).',
      fail: 'The page is very large ({kb} KB).',
      recommendation:
        'Large pages load slowly — especially on mobile networks. Often caused by unoptimised site-builder themes or embedded content.',
    },
    impressum: {
      label: 'Legal notice',
      ok: 'A legal notice is linked.',
      warn: 'The legal notice is hard to find.',
      fail: 'No legal notice link was found.',
      recommendation:
        'In Switzerland, a legal notice is mandatory for business websites (UCA art. 3) — missing it risks warnings and looks untrustworthy.',
    },
    datenschutz: {
      label: 'Privacy policy',
      ok: 'A privacy policy is linked.',
      warn: 'The privacy policy is hard to find.',
      fail: 'No privacy policy link was found.',
      recommendation:
        'The revised Swiss Data Protection Act (FADP) requires a privacy policy as soon as you process personal data — practically every website does.',
    },
  },
  errors: {
    invalid_url: 'That does not look like a valid website address. Example: www.yourcompany.ch',
    blocked_url: 'We cannot check this address for security reasons.',
    dns_error: 'We could not find this domain. Is the spelling correct?',
    unreachable: 'The website did not respond. Is it currently offline?',
    timeout: 'The website took too long to respond. Please try again in a moment.',
    not_html: 'There is no web page at this address (no HTML).',
    rate_limited: 'Too many checks in a short time. Please wait a few minutes.',
    turnstile_failed: 'The spam protection could not be verified. Please reload the page.',
    server_error: 'Something went wrong. Please try again later.',
    psi_unavailable: 'The Google performance test is currently unavailable.',
    not_analyzed: 'Please start the website check first.',
    invalid_email: 'Please enter a valid email address.',
    invalid_action: 'Invalid request.',
    method: 'Invalid request.',
  },
  bands: {
    good: {
      title: 'Solid foundation',
      text: 'Your website is in good shape. The remaining points unlock the last bit of potential.',
    },
    mid: {
      title: 'Good, with clear potential',
      text: 'The foundation stands, but you are giving away visibility and trust. The findings below show where.',
    },
    low: {
      title: 'Clear need for action',
      text: 'Your website is currently holding you back — on Google, in security, or on phones. The good news: everything below is fixable.',
    },
  },
  ui: {
    urlLabel: 'Your website address',
    urlPlaceholder: 'www.yourcompany.ch',
    submit: 'Check website',
    running: 'Checking your website …',
    progressOf: 'Checking',
    scoreOf: 'of 100 points',
    resultFor: 'Result for',
    psiTitle: 'Google performance (mobile)',
    psiLoading: 'Google is measuring your loading speed … this takes up to 40 seconds.',
    psiScoreLabel: 'Performance score',
    psiLcp: 'Largest element visible (LCP)',
    psiCls: 'Layout stability (CLS)',
    psiInp: 'Responsiveness (INP)',
    reportTitle: 'Get the detailed report by email',
    reportText:
      'We will send you the analysis with all recommendations — and follow up personally if you have questions.',
    emailLabel: 'Email',
    nameLabel: 'Name / company (optional)',
    reportSubmit: 'Request report',
    reportSuccess: 'Thank you! The report is on its way to your inbox.',
    reportConsent: 'By submitting you agree to the processing as per our privacy policy.',
    ctaTitle: 'Want to discuss the findings?',
    ctaButton: 'Book a free intro call',
    retry: 'Try again',
    checkAnother: 'Check another website',
    disclaimer:
      'Automated analysis of the home page. No substitute for a full audit or legal advice.',
  },
};
