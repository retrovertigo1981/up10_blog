import type { Page, PodcastEpisodeSummary } from "@up10/api-client";
import { Link } from "react-router";

import { ButtonLink } from "./ui/button";
import { Image } from "./ui/image";

const FALLBACK_SUBTITLE =
  "Conversaciones sobre música, creatividad, cultura e industria con quienes hacen que la escena suene.";

export function PodcastBand({
  episode,
  page,
}: {
  episode: PodcastEpisodeSummary | null;
  page: Page | null;
}) {
  const title = page?.title || "UP10 Podcast";
  const subtitle = page?.hero.subtitle || FALLBACK_SUBTITLE;
  const image = episode?.thumbnail ?? page?.hero.image ?? null;

  return (
    <section aria-labelledby="podcast-band-title" className="bg-paper py-16 lg:py-24">
      <div className="container-up10 grid items-center gap-10 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)] lg:gap-16">
        <div data-reveal>
          {image ? (
            <Link to="/podcast" className="block" aria-label={`Ir a ${title}`}>
              <Image data={image} ratio="16:9" parallax />
            </Link>
          ) : (
            <div className="bg-wine rounded-card aspect-video w-full" aria-hidden="true" />
          )}
        </div>

        <div data-reveal>
          <p className="font-heading text-wine text-sm uppercase tracking-[0.12em]">
            / Podcast UP10
          </p>

          <h2
            id="podcast-band-title"
            className="font-heading text-wine mt-3 text-[clamp(2.5rem,5vw,4rem)] font-normal uppercase leading-none"
          >
            {title}
          </h2>

          <p className="text-ink/75 mt-5 max-w-md text-[17px] leading-relaxed">{subtitle}</p>

          {episode ? (
            <p className="text-ink/60 mt-4 max-w-md text-sm leading-relaxed">
              Último episodio: <span className="text-wine font-semibold">{episode.title}</span>
              {episode.duration ? ` · ${episode.duration}` : ""}
            </p>
          ) : (
            <p className="text-ink/60 mt-4 max-w-md text-sm leading-relaxed">
              Muy pronto publicaremos los primeros capítulos. Síguenos para escucharlos completos.
            </p>
          )}

          <ButtonLink to="/podcast" variant="primary" className="mt-8">
            Ver episodios →
          </ButtonLink>
        </div>
      </div>
    </section>
  );
}
