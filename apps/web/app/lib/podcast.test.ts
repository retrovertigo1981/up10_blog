import { describe, expect, it } from "vitest";

import {
  formatPodcastDate,
  podcastEpisodeLabel,
  podcastGuestsLine,
  podcastMetaLine,
} from "./podcast";

const episode = {
  episodeNumber: 3,
  season: 1,
  duration: "48:20",
  publishedAt: "2026-12-10T15:00:00.000Z",
  guests: [{ name: "Camila Rojas" }, { name: "Ignacio Fuentes" }],
};

describe("helpers de podcast", () => {
  it("arma la etiqueta y la línea de metadatos del episodio", () => {
    expect(podcastEpisodeLabel(3)).toBe("EP. 03");
    expect(podcastEpisodeLabel(null)).toBe("");
    expect(podcastMetaLine(episode)).toBe("EP. 03 · T1 · 48:20");
  });

  it("incluye la fecha cuando se pide", () => {
    expect(podcastMetaLine(episode, { includeDate: true })).toContain("EP. 03 · T1 · 48:20");
    expect(formatPodcastDate(episode.publishedAt)).toContain("2026");
  });

  it("arma la línea de invitados solo si hay invitados", () => {
    expect(podcastGuestsLine(episode)).toBe("Con Camila Rojas, Ignacio Fuentes");
    expect(podcastGuestsLine({ guests: [] })).toBe("");
  });
});
