import type { Route } from "./+types/podcast";

import { type ShouldRevalidateFunctionArgs, useSearchParams } from "react-router";

import { ApiClientError } from "@up10/api-client";

import { ArticleBody } from "~/components/article-body";
import { JsonLd } from "~/components/json-ld";
import { PodcastEpisodeCard } from "~/components/podcast-episode-card";
import { PodcastEpisodeModal } from "~/components/podcast-episode-modal";
import { Breadcrumbs } from "~/components/ui/breadcrumbs";
import { ComingSoon } from "~/components/ui/coming-soon";
import { Image } from "~/components/ui/image";
import { api, siteUrl } from "~/lib/api";
import { institutionalPage } from "~/lib/institutional";
import { defaultOgMetadata } from "~/lib/seo";

const YOUTUBE_URL = "https://www.youtube.com/@up10";

async function loadEpisodes() {
  try {
    const { data, meta } = await api.podcast({ perPage: 100 });
    return { episodes: data, pagination: meta?.pagination ?? null };
  } catch (error) {
    // Permite desplegar el frontend antes que el plugin 0.4.0: la sección queda vacía.
    if (error instanceof ApiClientError && error.status === 404) {
      return { episodes: [], pagination: null };
    }

    throw error;
  }
}

async function loadPodcast() {
  const [page, episodeData] = await Promise.all([
    api
      .page("podcast")
      .then(({ data }) => data)
      .catch((error) => {
        if (error instanceof ApiClientError && error.status === 404) {
          return null;
        }

        throw error;
      }),
    loadEpisodes(),
  ]);

  return {
    page,
    episodes: episodeData.episodes,
    pagination: episodeData.pagination,
  };
}

export async function loader() {
  return loadPodcast();
}

export async function clientLoader() {
  return loadPodcast();
}
clientLoader.hydrate = import.meta.env.VITE_LIVE_CONTENT !== "false";

export function shouldRevalidate({
  currentUrl,
  nextUrl,
  defaultShouldRevalidate,
}: ShouldRevalidateFunctionArgs) {
  if (currentUrl.pathname !== nextUrl.pathname) {
    return defaultShouldRevalidate;
  }

  // Abrir o cerrar el modal solo cambia `episodio`: no hace falta recargar la galería.
  const current = new URL(currentUrl);
  const next = new URL(nextUrl);
  current.searchParams.delete("episodio");
  next.searchParams.delete("episodio");

  if (current.search === next.search) {
    return false;
  }

  return defaultShouldRevalidate;
}

export const meta: Route.MetaFunction = ({ loaderData }) => {
  const page = loaderData?.page;
  const fallback = institutionalPage("podcast");
  const title = page?.seo.title || page?.hero.title || fallback.title;
  const description = page?.seo.description || page?.hero.subtitle || fallback.description;
  const canonical = `${siteUrl}/podcast`;

  return [
    { title: `${title} — UP10` },
    { name: "description", content: description },
    { property: "og:type", content: "website" },
    { property: "og:title", content: title },
    { property: "og:description", content: description },
    { property: "og:url", content: canonical },
    ...defaultOgMetadata(),
    ...(page?.seo.noindex ? [{ name: "robots", content: "noindex" }] : []),
    { tagName: "link", rel: "canonical", href: canonical },
  ];
};

export default function Podcast({ loaderData }: Route.ComponentProps) {
  const { page, episodes } = loaderData;
  const fallback = institutionalPage("podcast");
  const [searchParams, setSearchParams] = useSearchParams();

  const title = page?.hero.title || fallback.title;
  const subtitle = page?.hero.subtitle || fallback.description;
  const description = page?.seo.description || subtitle;

  const activeSlug = searchParams.get("episodio");
  const activeEpisode = activeSlug
    ? (episodes.find((episode) => episode.slug === activeSlug) ?? null)
    : null;

  function openEpisode(slug: string) {
    const next = new URLSearchParams(searchParams);
    next.set("episodio", slug);
    setSearchParams(next);
  }

  function closeEpisode() {
    if (!searchParams.has("episodio")) return;

    const next = new URLSearchParams(searchParams);
    next.delete("episodio");
    setSearchParams(next, { replace: true });
  }

  const jsonLd = {
    "@context": "https://schema.org",
    "@type": "PodcastSeries",
    name: title,
    url: `${siteUrl}/podcast`,
    description,
    inLanguage: "es-CL",
    sameAs: [YOUTUBE_URL],
    publisher: {
      "@type": "Organization",
      name: "UP10",
      url: siteUrl,
    },
    ...(page?.hero.image ? { image: page.hero.image.src } : {}),
    ...(episodes.length > 0
      ? {
          hasPart: episodes.slice(0, 30).map((episode) => ({
            "@type": "PodcastEpisode",
            name: episode.title,
            url: `${siteUrl}/podcast/${episode.slug}`,
            ...(episode.episodeNumber ? { episodeNumber: episode.episodeNumber } : {}),
            datePublished: episode.publishedAt,
            ...(episode.durationIso ? { duration: episode.durationIso } : {}),
          })),
        }
      : {}),
  };

  return (
    <>
      <JsonLd data={jsonLd} />

      <section className="container-up10 py-10 lg:py-16">
        <Breadcrumbs items={[{ label: "Inicio", href: "/" }, { label: "Podcast" }]} />

        <header className="border-wine/15 mt-6 border-b pb-8">
          <p className="font-heading text-wine text-sm uppercase tracking-[0.12em]">/ Podcast</p>
          <h1 className="font-heading text-wine mt-3 text-[clamp(3rem,7vw,6rem)] font-normal uppercase leading-none">
            {title}
          </h1>
          <p className="text-ink/70 mt-4 max-w-2xl text-lg leading-relaxed">{subtitle}</p>
        </header>

        {episodes.length > 0 ? (
          <section aria-labelledby="episodios-title" className="mt-10">
            <div className="flex flex-wrap items-end justify-between gap-4">
              <div>
                <p className="font-heading text-wine text-sm uppercase tracking-[0.12em]">
                  / Capítulos
                </p>
                <h2
                  id="episodios-title"
                  className="font-heading text-wine mt-2 text-[clamp(2.25rem,5vw,4rem)] font-normal uppercase leading-none"
                >
                  Episodios
                </h2>
              </div>

              <a
                href={YOUTUBE_URL}
                target="_blank"
                rel="noreferrer noopener"
                className="text-ink/70 hover:text-wine pb-1 text-[13px] uppercase tracking-[0.06em] underline decoration-2 underline-offset-4"
              >
                Ver canal en YouTube →
              </a>
            </div>

            <div className="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
              {episodes.map((episode, index) => (
                <PodcastEpisodeCard
                  key={episode.id}
                  episode={episode}
                  priority={index === 0}
                  onOpen={openEpisode}
                />
              ))}
            </div>
          </section>
        ) : (
          <>
            {page?.hero.image ? (
              <div className="mx-auto mt-8 max-w-4xl">
                <Image
                  data={page.hero.image}
                  ratio="16:9"
                  priority
                  sizes="(min-width: 1024px) 896px, 100vw"
                />
              </div>
            ) : null}

            {page?.html?.trim() ? (
              <div className="mt-10 max-w-3xl">
                <ArticleBody html={page.html} emptyMessage="Próximamente." />
              </div>
            ) : (
              <div className="mt-10">
                <ComingSoon
                  variant="card"
                  title={title}
                  description={description}
                  cta={{ label: "Visitar YouTube", href: YOUTUBE_URL }}
                />
              </div>
            )}
          </>
        )}
      </section>

      {activeEpisode ? (
        <PodcastEpisodeModal
          key={activeEpisode.slug}
          episode={activeEpisode}
          onClose={closeEpisode}
        />
      ) : null}
    </>
  );
}
