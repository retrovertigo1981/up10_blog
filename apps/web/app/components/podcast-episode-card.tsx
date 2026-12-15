import type { PodcastEpisodeSummary } from "@up10/api-client";
import { Play } from "lucide-react";
import type { MouseEvent } from "react";
import { Link } from "react-router";

import { formatPodcastDate, podcastGuestsLine, podcastMetaLine } from "~/lib/podcast";

import { Image } from "./ui/image";

export function PodcastEpisodeCard({
  episode,
  priority = false,
  onOpen,
}: {
  episode: PodcastEpisodeSummary;
  priority?: boolean;
  onOpen?: (slug: string) => void;
}) {
  const meta = podcastMetaLine(episode);
  const guests = podcastGuestsLine(episode);

  function handleClick(event: MouseEvent<HTMLAnchorElement>) {
    if (!onOpen) return;
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
      return;
    }

    event.preventDefault();
    onOpen(episode.slug);
  }

  return (
    <article data-reveal className="group h-full">
      <Link
        to={`/podcast/${episode.slug}`}
        aria-haspopup="dialog"
        onClick={handleClick}
        className="bg-paper border-wine/15 hover:border-wine/35 rounded-card flex h-full flex-col overflow-hidden border transition-colors"
      >
        <div className="relative">
          <Image
            data={episode.thumbnail}
            ratio="16:9"
            priority={priority}
            className="rounded-none"
            imgClassName="transition-transform duration-500 group-hover:scale-[1.04]"
            sizes="(min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw"
          />

          <div
            aria-hidden="true"
            className="absolute inset-0 bg-gradient-to-t from-black/50 via-transparent to-transparent"
          />

          {episode.episodeNumber ? (
            <span className="bg-cream text-wine font-heading rounded-button absolute left-3 top-3 px-2.5 py-1 text-[11px] uppercase tracking-[0.12em]">
              {`EP. ${String(episode.episodeNumber).padStart(2, "0")}`}
            </span>
          ) : null}

          <span aria-hidden="true" className="absolute inset-0 flex items-center justify-center">
            <span className="bg-wine text-cream flex size-14 items-center justify-center rounded-full shadow-lg transition-transform duration-300 group-hover:scale-105">
              <Play className="size-6" fill="currentColor" />
            </span>
          </span>
        </div>

        <div className="flex flex-1 flex-col p-5">
          {meta ? (
            <p className="font-heading text-wine text-[11px] uppercase tracking-[0.12em]">{meta}</p>
          ) : null}

          <h3 className="font-heading group-hover:text-wine mt-2 text-[1.35rem] leading-[1.15] transition-colors">
            {episode.title}
          </h3>

          {episode.dek ? (
            <p className="text-ink/70 mt-2 line-clamp-2 text-sm leading-relaxed">{episode.dek}</p>
          ) : null}

          <div className="mt-auto pt-4">
            {guests ? (
              <p className="text-wine/80 text-xs font-medium uppercase tracking-[0.06em]">
                {guests}
              </p>
            ) : null}
            <p className="text-ink/50 mt-1 text-xs">{formatPodcastDate(episode.publishedAt)}</p>
          </div>
        </div>
      </Link>
    </article>
  );
}
