import type { Route } from "./+types/podcast-episode";

import { ApiClientError } from "@up10/api-client";

import { PodcastEpisodePage } from "~/components/podcast-episode-page";
import { ButtonLink } from "~/components/ui/button";
import { api, siteUrl } from "~/lib/api";
import { imageMimeType } from "~/lib/seo";

/** Ruta de relleno para que el build prerenderice aunque no haya episodios aún. */
const EMPTY_SLUG = "sin-episodios";

async function loadEpisode(slug: string) {
  try {
    const { data } = await api.podcastEpisode(slug);
    return { episode: data };
  } catch (error) {
    if (error instanceof ApiClientError && error.status === 404) {
      if (slug === EMPTY_SLUG) {
        return { episode: null };
      }

      throw new Response("Episodio no encontrado", { status: 404 });
    }

    throw error;
  }
}

export async function loader({ params }: Route.LoaderArgs) {
  return loadEpisode(params.slug);
}

export async function clientLoader({ params }: Route.ClientLoaderArgs) {
  return loadEpisode(params.slug);
}
clientLoader.hydrate = import.meta.env.VITE_LIVE_CONTENT !== "false";

export const meta: Route.MetaFunction = ({ loaderData }) => {
  const episode = loaderData?.episode;

  if (!episode) {
    return [{ title: "Episodio — UP10" }, { name: "robots", content: "noindex" }];
  }

  const canonical = episode.seo.canonical || `${siteUrl}/podcast/${episode.slug}`;
  const ogImage = episode.seo.ogImage ?? episode.thumbnail;

  return [
    { title: `${episode.seo.title} — UP10` },
    { name: "description", content: episode.seo.description },
    { property: "og:type", content: "article" },
    { property: "og:title", content: episode.seo.title },
    { property: "og:description", content: episode.seo.description },
    { property: "og:url", content: canonical },
    { property: "og:image", content: ogImage.src },
    { property: "og:image:width", content: String(ogImage.width) },
    { property: "og:image:height", content: String(ogImage.height) },
    { property: "og:image:type", content: imageMimeType(ogImage) },
    { property: "og:image:alt", content: ogImage.alt },
    { property: "article:published_time", content: episode.publishedAt },
    { property: "article:modified_time", content: episode.updatedAt },
    { name: "twitter:card", content: "summary_large_image" },
    { name: "twitter:title", content: episode.seo.title },
    { name: "twitter:description", content: episode.seo.description },
    { name: "twitter:image", content: ogImage.src },
    { name: "twitter:image:alt", content: ogImage.alt },
    ...(episode.seo.noindex ? [{ name: "robots", content: "noindex" }] : []),
    { tagName: "link", rel: "canonical", href: canonical },
  ];
};

export default function PodcastEpisodeRoute({ loaderData }: Route.ComponentProps) {
  const { episode } = loaderData;

  if (!episode) {
    return (
      <section className="container-up10 flex min-h-[60vh] flex-col justify-center py-16 lg:py-24">
        <p className="font-heading text-wine text-sm uppercase tracking-[0.12em]">/ Podcast</p>
        <h1 className="font-heading text-wine mt-3 text-[clamp(2.5rem,5vw,4rem)] font-normal uppercase leading-none">
          Episodio no encontrado
        </h1>
        <p className="text-ink/70 mt-4 max-w-lg text-lg leading-relaxed">
          Todavía no hay episodios publicados o el enlace cambió.
        </p>
        <ButtonLink to="/podcast" className="mt-8 w-fit">
          Ver todos los episodios →
        </ButtonLink>
      </section>
    );
  }

  return <PodcastEpisodePage episode={episode} />;
}
