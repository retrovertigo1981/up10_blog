import type { Route } from "./+types/nosotros";

import { ApiClientError, type Page } from "@up10/api-client";

import { AboutStats } from "~/components/about/about-stats";
import { PartnerGrid } from "~/components/about/partner-grid";
import { PlansSection, type PlansMeta } from "~/components/about/plans-section";
import { ArticleBody } from "~/components/article-body";
import { JsonLd } from "~/components/json-ld";
import { Breadcrumbs } from "~/components/ui/breadcrumbs";
import { Image } from "~/components/ui/image";
import { SectionHeading } from "~/components/ui/section-heading";
import { api, siteUrl } from "~/lib/api";
import { defaultOgMetadata } from "~/lib/seo";

/**
 * Contenido de respaldo mientras la página `nosotros` no exista en el CMS.
 * En cuanto se cree la página en WordPress, ese contenido manda.
 */
const DEFAULT_ABOUT_PAGE: Page = {
  slug: "nosotros",
  title: "Nosotros",
  hero: {
    title: "¿Quiénes somos?",
    subtitle: "Más música, menos problemas.",
  },
  html: `
    <ul className="font-dek">
      <li>UP10 es un medio de comunicación y revista digital especializada en música.</li>
      <li>También somos productora de eventos y plataforma de creación de contenido sobre artistas y cultura musical.</li>
      <li>Desde 2018 acercamos la música mediante entrevistas, coberturas, experiencias en vivo y contenido informativo y de entretenimiento.</li>
      <li>Nuestro lema es <strong>“Más música, menos problemas”</strong>.</li>
    </ul>
  `,
  seo: {
    title: "Nosotros",
    description:
      "UP10 es un medio de comunicación, revista digital y productora de eventos especializada en música.",
    noindex: false,
  },
};

const FALLBACK_PLANS_META: PlansMeta = {
  plansPublic: false,
  showPrices: false,
  plansTitle: "Planes y servicios",
  plansIntro: "",
  plansCtaLabel: "Solicita la propuesta",
  plansCtaUrl: "mailto:prensa@up10.cl",
};

async function loadAbout() {
  let page: Page | null = null;

  try {
    page = (await api.page("nosotros")).data;
  } catch (error) {
    if (!(error instanceof ApiClientError && error.status === 404)) {
      throw error;
    }
  }

  // Los endpoints nuevos pueden no existir todavía en el CMS desplegado.
  // Si responden 404, la página se degrada a sus valores por defecto; cualquier
  // otro error sí se propaga.
  const results = await Promise.allSettled([api.stats(), api.partners(), api.plans()]);

  for (const result of results) {
    if (
      result.status === "rejected" &&
      !(result.reason instanceof ApiClientError && result.reason.status === 404)
    ) {
      throw result.reason;
    }
  }

  let stats = results[0].status === "fulfilled" ? results[0].value.data : [];
  const partners = results[1].status === "fulfilled" ? results[1].value.data : [];
  const plansEnvelope = results[2].status === "fulfilled" ? results[2].value : null;

  // Mientras `/stats` no exista en el CMS, reutiliza las cifras del home.
  if (results[0].status === "rejected") {
    try {
      stats = (await api.home()).data.stats;
    } catch {
      stats = [];
    }
  }

  const plansMeta: PlansMeta = {
    plansPublic: plansEnvelope?.meta?.plansPublic ?? FALLBACK_PLANS_META.plansPublic,
    showPrices: plansEnvelope?.meta?.showPrices ?? FALLBACK_PLANS_META.showPrices,
    plansTitle: plansEnvelope?.meta?.plansTitle ?? FALLBACK_PLANS_META.plansTitle,
    plansIntro: plansEnvelope?.meta?.plansIntro ?? FALLBACK_PLANS_META.plansIntro,
    plansCtaLabel: plansEnvelope?.meta?.plansCtaLabel ?? FALLBACK_PLANS_META.plansCtaLabel,
    plansCtaUrl: plansEnvelope?.meta?.plansCtaUrl ?? FALLBACK_PLANS_META.plansCtaUrl,
  };

  return {
    page: page ?? DEFAULT_ABOUT_PAGE,
    stats,
    partners,
    plans: plansEnvelope?.data ?? [],
    plansMeta,
  };
}

export async function loader() {
  return loadAbout();
}

export async function clientLoader() {
  return loadAbout();
}
clientLoader.hydrate = import.meta.env.VITE_LIVE_CONTENT !== "false";

export const meta: Route.MetaFunction = ({ loaderData }) => {
  const page = loaderData?.page ?? DEFAULT_ABOUT_PAGE;
  const canonical = `${siteUrl}/nosotros`;

  return [
    { title: `${page.seo.title} — UP10` },
    { name: "description", content: page.seo.description },
    { property: "og:type", content: "website" },
    { property: "og:title", content: page.seo.title },
    { property: "og:description", content: page.seo.description },
    { property: "og:url", content: canonical },
    ...defaultOgMetadata(),
    { tagName: "link", rel: "canonical", href: canonical },
  ];
};

export default function NosotrosRoute({ loaderData }: Route.ComponentProps) {
  const { page, stats, partners, plans, plansMeta } = loaderData;

  const jsonLd = {
    "@context": "https://schema.org",
    "@type": "AboutPage",
    name: page.hero.title,
    url: `${siteUrl}/nosotros`,
    description: page.seo.description,
  };

  return (
    <>
      <JsonLd data={jsonLd} />

      <article>
        <header className="container-up10 py-10 lg:py-16">
          <div className="mx-auto max-w-4xl">
            <Breadcrumbs items={[{ label: "Inicio", href: "/" }, { label: page.hero.title }]} />

            <div className="mt-6">
              <p className="font-heading text-wine text-sm uppercase tracking-[0.12em]">/ UP10</p>

              <h1 className="font-heading text-wine mt-3 text-[clamp(2.6rem,6vw,5rem)] font-normal leading-[1.02]">
                {page.hero.title}
              </h1>

              {page.hero.subtitle ? (
                <p className="font-dek text-ink/75 mt-4 max-w-2xl text-lg leading-relaxed">
                  {page.hero.subtitle}
                </p>
              ) : null}
            </div>
          </div>

          {page.hero.image ? (
            <div className="font-dek mx-auto mt-10 max-w-5xl">
              <Image
                data={page.hero.image}
                ratio="16:9"
                priority
                sizes="(min-width: 1024px) 1024px, 100vw"
              />
            </div>
          ) : null}
        </header>

        <section className="container-up10 font-dek py-6 lg:py-10">
          <div className="grid gap-10 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,0.85fr)] lg:items-start">
            <div className="mx-auto w-full max-w-3xl lg:mx-0">
              <ArticleBody
                html={page.html}
                className="font-dek"
                emptyMessage="El contenido de esta página aún no está disponible."
              />
            </div>

            <AboutStats stats={stats} />
          </div>
        </section>

        <section
          aria-labelledby="marcas-title"
          className="bg-wine text-cream font-dek py-14 lg:py-20"
        >
          <div className="container-up10">
            <div className="w-full lg:flex lg:justify-center">
              <SectionHeading
                id="marcas-title"
                eyebrow="/ Marcas"
                tone="cream"
                eyebrowClassName="font-dek tracking-[0.14em] lg:text-center lg:pb-4"
                headingClassName="mx-auto lg:max-w-none lg:whitespace-nowrap"
              >
                Marcas que confían en nosotros
              </SectionHeading>
            </div>

            <PartnerGrid partners={partners} className="mt-10 lg:mt-14" />
          </div>
        </section>

        <PlansSection plans={plans} meta={plansMeta} />
      </article>
    </>
  );
}
