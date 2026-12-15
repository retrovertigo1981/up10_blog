import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { MemoryRouter } from "react-router";
import { describe, expect, it, vi } from "vitest";

import type { PodcastEpisodeSummary } from "@up10/api-client";

import { PodcastEpisodeCard } from "./podcast-episode-card";

const episode: PodcastEpisodeSummary = {
  id: 101,
  slug: "episodio-de-prueba",
  title: "Episodio de prueba",
  dek: "Una conversación sobre música chilena.",
  episodeNumber: 3,
  season: 1,
  publishedAt: "2026-12-10T15:00:00.000Z",
  duration: "48:20",
  durationSeconds: 2900,
  durationIso: "PT48M20S",
  thumbnail: {
    src: "https://images.example.test/podcast.jpg",
    width: 1280,
    height: 720,
    alt: "Miniatura del episodio de prueba",
    srcset: "",
  },
  video: { provider: "youtube", id: "M7lc1UVf-VE" },
  guests: [{ name: "Camila Rojas", role: "Periodista" }],
  source: "manual",
};

function renderCard(onOpen?: (slug: string) => void) {
  return render(
    <MemoryRouter>
      <PodcastEpisodeCard episode={episode} onOpen={onOpen} />
    </MemoryRouter>,
  );
}

describe("PodcastEpisodeCard", () => {
  it("muestra los datos del episodio y enlaza a su página", () => {
    renderCard();

    expect(screen.getByText("EP. 03 · T1 · 48:20")).toBeInTheDocument();
    expect(screen.getByRole("heading", { name: "Episodio de prueba" })).toBeInTheDocument();
    expect(screen.getByText("Con Camila Rojas")).toBeInTheDocument();

    const link = screen.getByRole("link");
    expect(link).toHaveAttribute("href", "/podcast/episodio-de-prueba");
    expect(link).toHaveAttribute("aria-haspopup", "dialog");
  });

  it("abre el modal al hacer clic normal", async () => {
    const onOpen = vi.fn();
    const user = userEvent.setup();

    renderCard(onOpen);

    await user.click(screen.getByRole("link"));

    expect(onOpen).toHaveBeenCalledWith("episodio-de-prueba");
  });
});
