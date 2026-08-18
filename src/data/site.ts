// Single source of truth — site-wide constants

export interface NavItem {
  label: string;
  href: string;
}

export interface Address {
  street: string;
  zip: string;
  city: string;
  region: string;
  country: string;
}

export interface Social {
  github: string;
  linkedin?: string;
  instagram?: string;
  googleBusiness?: string;
}

export interface Project {
  /** Stable key — used to map to the screenshot asset in ProjectsTeaser.astro */
  id: 'ecs' | 'carrosserie-root';
  name: string;
  text: string;
  url: string;
  /** Domain shown in the browser-chrome bar of the framed screenshot */
  domain: string;
}

export interface Value {
  title: string;
  text: string;
}

export const site = {
  name: 'Swissly IT Solutions',
  legalName: 'Swissly IT Solutions KLG',
  claim: 'Webseiten, die einfach laufen.',
  tagline: 'Digital Innovation & Trust',
  email: 'info@swisslyit.ch',
  address: {
    street: 'Pilatusweg 23',
    zip: '6030',
    city: 'Ebikon',
    region: 'Luzern',
    country: 'CH',
  } satisfies Address,
  hours: 'Mo–Fr 09:00–17:00 Uhr',
  areaServed: 'Zentralschweiz',
  hourlyRate: 140,
  commercialRegister: 'CHE-288.328.570',
  vat: 'Aktuell nicht MWST-pflichtig',
  statusBar: 'Available · Hosted in Switzerland 🇨🇭',
  social: {
    github: 'https://github.com/SwisslyITSolutions',
    instagram: 'https://www.instagram.com/swisslyit/',
    googleBusiness: 'https://maps.app.goo.gl/nzzBwrseiQyhLioR8',
  } satisfies Social,
  nav: [
    { label: 'Leistungen', href: '/leistungen/' },
    { label: 'Über uns', href: '/ueber-uns/' },
    { label: 'FAQ', href: '/faq/' },
    { label: 'Kontakt', href: '/kontakt/' },
  ] satisfies NavItem[],
  ctaLabel: 'Erstgespräch anfragen',
  ctaHref: '/erstgespraech/',
  projectsLabel: 'Aktuelle Projekte',
  projects: [
    {
      id: 'ecs',
      name: 'ECS – Errante Car Solutions',
      text: 'Autohandel und Occasionen in Ebikon. Eine moderne, schnelle Website (Astro, zweisprachig), umgesetzt von Swissly.',
      url: 'https://ecs-luzern.ch',
      domain: 'ecs-luzern.ch',
    },
    {
      id: 'carrosserie-root',
      name: 'Carrosserie Root GmbH',
      text: 'Carrosserie und Spritzwerk in Root LU. One-Pager mit Galerie, Kundenstimmen und spamgeschütztem Kontaktformular, umgesetzt von Swissly.',
      url: 'https://www.carrosserie-root.ch',
      domain: 'carrosserie-root.ch',
    },
  ] satisfies Project[],
  values: [
    {
      title: 'Verständlichkeit',
      text: 'Wir erklären IT so, dass Sie sie verstehen. Kein Fachjargon, keine kryptischen Abkürzungen. Klartext statt Kauderwelsch.',
    },
    {
      title: 'Verlässlichkeit',
      text: 'Ruhige, präzise Arbeit auch unter Druck. Wir halten Termine und Budgets ein, sind erreichbar und liefern, was wir versprechen.',
    },
    {
      title: 'Praxisnähe',
      text: 'Keine Theoriegebäude, keine überdimensionierten Lösungen. Wir bauen, was in Ihrem Geschäftsalltag wirklich funktioniert.',
    },
  ] satisfies Value[],
} as const;
