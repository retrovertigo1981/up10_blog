import type { Page } from "@up10/api-client";
import { Link } from "react-router";

import { ButtonLink } from "./ui/button";

const FALLBACK_SUBTITLE =
  "Conversaciones sobre música, creatividad, cultura e industria con quienes hacen que la escena suene.";

export function PodcastBand({ page }: { page: Page | null }) {
  const title = page?.title || "UP10 Podcast";
  const subtitle = page?.hero.subtitle || FALLBACK_SUBTITLE;

  return (
    <section aria-labelledby="podcast-band-title" className="bg-paper py-16 lg:py-24">
      <div className="container-up10">
        <div className="mx-auto grid max-w-4xl items-center gap-10 lg:grid-cols-[minmax(0,360px)_minmax(0,1fr)] lg:gap-14">
          <div data-reveal className="mx-auto w-full max-w-[360px] lg:mx-0">
            <Link to="/podcast" className="block" aria-label={`Ir a ${title}`}>
              <picture className="block">
                <source type="image/webp" srcSet="/logo_up10_podcast.webp" />
                <img
                  src="/logo_up10_podcast.png"
                  alt="Sin miedo al éxito — UP10 Podcast"
                  width={1254}
                  height={1254}
                  loading="lazy"
                  decoding="async"
                  className="rounded-card block aspect-square w-full object-cover"
                />
              </picture>
            </Link>
          </div>

          <div data-reveal className="text-center lg:text-left">
            <p className="font-heading text-wine text-sm uppercase tracking-[0.12em]">
              / Podcast UP10
            </p>

            <h2
              id="podcast-band-title"
              className="font-heading text-wine mt-3 text-[clamp(2.5rem,5vw,4rem)] font-normal uppercase leading-none"
            >
              {title}
            </h2>

            <p className="text-ink/75 mx-auto mt-5 max-w-lg text-[17px] leading-relaxed lg:mx-0">
              {subtitle}
            </p>

            <ButtonLink to="/podcast" variant="primary" className="mt-8">
              Ver episodios →
            </ButtonLink>
          </div>
        </div>
      </div>
    </section>
  );
}
