import type { PodcastEpisodeSummary } from "@up10/api-client";

const dateFormatter = new Intl.DateTimeFormat("es-CL", {
  day: "numeric",
  month: "short",
  year: "numeric",
  timeZone: "America/Santiago",
});

export function formatPodcastDate(value: string) {
  return dateFormatter.format(new Date(value)).replace(/\.$/, "");
}

export function podcastEpisodeLabel(episodeNumber: number | null) {
  return episodeNumber ? `EP. ${String(episodeNumber).padStart(2, "0")}` : "";
}

export function podcastMetaParts(
  episode: Pick<PodcastEpisodeSummary, "episodeNumber" | "season" | "duration" | "publishedAt">,
  options: { includeDate?: boolean } = {},
) {
  const parts: string[] = [];
  const episodeLabel = podcastEpisodeLabel(episode.episodeNumber);

  if (episodeLabel) parts.push(episodeLabel);
  if (episode.season) parts.push(`T${episode.season}`);
  if (episode.duration) parts.push(episode.duration);
  if (options.includeDate) parts.push(formatPodcastDate(episode.publishedAt));

  return parts;
}

export function podcastMetaLine(
  episode: Pick<PodcastEpisodeSummary, "episodeNumber" | "season" | "duration" | "publishedAt">,
  options: { includeDate?: boolean } = {},
) {
  return podcastMetaParts(episode, options).join(" · ");
}

export function podcastGuestsLine(episode: Pick<PodcastEpisodeSummary, "guests">) {
  if (episode.guests.length === 0) return "";

  return `Con ${episode.guests.map((guest) => guest.name).join(", ")}`;
}
