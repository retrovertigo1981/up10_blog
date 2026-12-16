import type { PodcastEpisode } from "@up10/api-client";

import { siteUrl } from "~/lib/api";
import { siteLogoUrl } from "~/lib/seo";

import { ArticleCard } from "./article-card";
import { JsonLd } from "./json-ld";
import { PodcastEpisodeBody, PodcastEpisodeHeader } from "./podcast-episode-details";
import { ShareButtons } from "./share-buttons";
import { ButtonLink } from "./ui/button";
import { Breadcrumbs } from "./ui/breadcrumbs";
import { SectionHeading } from "./ui/section-heading";
import { YouTubeLite } from "./youtube-lite";

export function PodcastEpisodePage({ episode }: { episode: PodcastEpisode }) {
  const episodeUrl = episode.seo.canonical || `${siteUrl}/podcast/${episode.slug}`;
  const image = episode.seo.ogImage ?? episode.thumbnail;

  const jsonLd = {
    "@context": "https://schema.org",
    "@graph": [
      {
        "@type": "PodcastEpisode",
        name: episode.title,
        description: episode.seo.description,
        url: episodeUrl,
        datePublished: episode.publishedAt,
        image: [image.src],
        ...(episode.episodeNumber ? { episodeNumber: episode.episodeNumber } : {}),
        ...(episode.season
          ? {
              partOfSeason: {
                "@type": "PodcastSeason",
                seasonNumber: episode.season,
              },
            }
          : {}),
        ...(episode.durationIso ? { duration: episode.durationIso } : {}),
        partOfSeries: {
          "@type": "PodcastSeries",
          name: "UP10 Podcast",
          url: `${siteUrl}/podcast`,
        },
        associatedMedia: {
          "@type": "VideoObject",
          name: episode.title,
          description: episode.seo.description,
          thumbnailUrl: [episode.thumbnail.src],
          uploadDate: episode.publishedAt,
          embedUrl: `https://www.youtube-nocookie.com/embed/${episode.video.id}`,
          contentUrl: `https://www.youtube.com/watch?v=${episode.video.id}`,
          ...(episode.durationIso ? { duration: episode.durationIso } : {}),
        },
        ...(episode.guests.length > 0
          ? {
              actor: episode.guests.map((guest) => ({
                "@type": "Person",
                name: guest.name,
                ...(guest.url ? { url: guest.url } : {}),
              })),
            }
          : {}),
        publisher: {
          "@type": "Organization",
          name: "UP10",
          url: siteUrl,
          logo: {
            "@type": "ImageObject",
            url: siteLogoUrl,
            width: 512,
            height: 512,
          },
        },
        inLanguage: "es-CL",
      },
      {
        "@type": "BreadcrumbList",
        itemListElement: [
          {
            "@type": "ListItem",
            position: 1,
            name: "Inicio",
            item: siteUrl,
          },
          {
            "@type": "ListItem",
            position: 2,
            name: "Podcast",
            item: `${siteUrl}/podcast`,
          },
          {
            "@type": "ListItem",
            position: 3,
            name: episode.title,
            item: episodeUrl,
          },
        ],
      },
    ],
  };

  return (
    <>
      <JsonLd data={jsonLd} />

      <article className="container-up10 py-10 lg:py-16">
        <div className="mx-auto max-w-4xl">
          <Breadcrumbs
            items={[
              { label: "Inicio", href: "/" },
              { label: "Podcast", href: "/podcast" },
              { label: episode.title },
            ]}
          />

          <PodcastEpisodeHeader episode={episode} titleAs="h1" className="mt-6" />
        </div>

        <div className="mx-auto mt-8 max-w-5xl">
          <YouTubeLite id={episode.video.id} title={episode.title} poster={episode.thumbnail} />
        </div>

        <div className="mx-auto mt-10 max-w-3xl">
          <PodcastEpisodeBody
            html={episode.descriptionHtml}
            guests={episode.guests}
            guestHeadingLevel="h2"
            emptyMessage="La descripción del episodio aún no está disponible."
          />

          <div className="border-wine/15 mt-10 flex flex-wrap items-center justify-between gap-4 border-t pt-6">
            <ButtonLink to="/podcast" variant="secondary" size="sm">
              ← Volver a Podcast
            </ButtonLink>

            <ShareButtons url={episodeUrl} title={episode.title} />
          </div>
        </div>

        {episode.related.length > 0 ? (
          <section aria-labelledby="podcast-related" className="mx-auto mt-16 max-w-6xl">
            <SectionHeading id="podcast-related" eyebrow="/ Sigue leyendo">
              Relacionados
            </SectionHeading>

            <div className="mt-8 grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
              {episode.related.map((post) => (
                <ArticleCard key={post.id} post={post} variant="standard" />
              ))}
            </div>
          </section>
        ) : null}
      </article>
    </>
  );
}
