import type { PodcastEpisodeSummary, PodcastGuest } from "@up10/api-client";

import { cn } from "~/lib/cn";
import { podcastMetaLine } from "~/lib/podcast";

import { ArticleBody } from "./article-body";
import { Image } from "./ui/image";

export function PodcastEpisodeHeader({
  episode,
  titleAs = "h1",
  className,
  titleClassName,
}: {
  episode: PodcastEpisodeSummary;
  titleAs?: "h1" | "h2";
  className?: string;
  titleClassName?: string;
}) {
  const Heading = titleAs;
  const meta = podcastMetaLine(episode, { includeDate: true });

  return (
    <header className={className}>
      {meta ? (
        <p className="font-heading text-wine text-xs uppercase tracking-[0.12em] sm:text-sm">
          {meta}
        </p>
      ) : null}

      <Heading
        className={cn(
          "font-heading text-wine mt-3 text-[clamp(2rem,5vw,4.25rem)] font-normal leading-[1.03]",
          titleClassName,
        )}
      >
        {episode.title}
      </Heading>

      {episode.dek ? (
        <p className="font-dek text-ink/80 mt-4 max-w-3xl text-[clamp(1rem,1.3vw,1.25rem)] leading-relaxed">
          {episode.dek}
        </p>
      ) : null}
    </header>
  );
}

function PodcastGuestItem({ guest }: { guest: PodcastGuest }) {
  return (
    <li className="flex items-start gap-4">
      {guest.image ? (
        <Image data={guest.image} ratio="1:1" className="size-16 shrink-0" sizes="64px" />
      ) : (
        <span
          aria-hidden="true"
          className="bg-wine text-cream font-heading rounded-card flex size-16 shrink-0 items-center justify-center text-2xl uppercase"
        >
          {guest.name.charAt(0)}
        </span>
      )}

      <div className="min-w-0">
        <p className="font-heading text-wine text-lg leading-tight">{guest.name}</p>
        {guest.role ? (
          <p className="text-ink/60 mt-1 text-xs uppercase tracking-[0.08em]">{guest.role}</p>
        ) : null}
        {guest.bio ? <p className="text-ink/70 mt-2 text-sm leading-relaxed">{guest.bio}</p> : null}
        {guest.url ? (
          <a
            href={guest.url}
            target="_blank"
            rel="noreferrer noopener"
            className="text-wine mt-2 inline-block text-xs uppercase tracking-[0.06em] underline decoration-2 underline-offset-4 hover:opacity-70"
          >
            Ver más →
          </a>
        ) : null}
      </div>
    </li>
  );
}

export function PodcastEpisodeBody({
  html,
  guests,
  guestHeadingLevel = "h2",
  emptyMessage,
  className,
}: {
  html: string;
  guests: PodcastGuest[];
  guestHeadingLevel?: "h2" | "h3";
  emptyMessage?: string;
  className?: string;
}) {
  const GuestsHeading = guestHeadingLevel;

  return (
    <div className={cn("space-y-10", className)}>
      {html.trim() ? (
        <ArticleBody html={html} className="max-w-3xl" />
      ) : emptyMessage ? (
        <p className="text-ink/60">{emptyMessage}</p>
      ) : null}

      {guests.length > 0 ? (
        <section className="border-wine/15 border-t pt-8">
          <GuestsHeading className="font-heading text-wine text-2xl font-normal uppercase">
            Invitados
          </GuestsHeading>

          <ul className="mt-5 grid gap-5 sm:grid-cols-2">
            {guests.map((guest, index) => (
              <PodcastGuestItem key={`${guest.name}-${index}`} guest={guest} />
            ))}
          </ul>
        </section>
      ) : null}
    </div>
  );
}
