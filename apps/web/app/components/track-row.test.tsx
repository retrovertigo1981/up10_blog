import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";

import type { Track } from "@up10/api-client";
import { TrackRow } from "./track-row";

const base: Track = {
  position: 2,
  previousPosition: 7,
  movement: "up",
  isNew: false,
  isReentry: false,
  weeksOnChart: 3,
  peakPosition: 2,
  weeksAtNo1: 0,
  title: "Canción de prueba",
  artist: "Artista de prueba",
  cover: {
    src: "https://images.example.test/cover.jpg",
    width: 400,
    height: 400,
    alt: "Portada de Canción de prueba",
    srcset: "",
  },
  spotifyUrl: "https://open.spotify.com/track/test",
  source: "spotify",
};

describe("TrackRow", () => {
  it("muestra posición anterior, semanas y peak", () => {
    render(
      <ul>
        <TrackRow track={base} />
      </ul>,
    );

    expect(screen.getByText("Posición anterior")).toBeInTheDocument();
    expect(screen.getByText("07", { selector: "dd" })).toBeInTheDocument();
    expect(screen.getByText("3", { selector: "dd" })).toBeInTheDocument();
    expect(screen.getByText("02", { selector: "dd" })).toBeInTheDocument();
  });

  it("marca un reingreso", () => {
    render(
      <ul>
        <TrackRow
          track={{
            ...base,
            previousPosition: null,
            movement: "reentry",
            isReentry: true,
            weeksOnChart: 9,
            peakPosition: 4,
          }}
        />
      </ul>,
    );

    expect(screen.getByText("Reingreso")).toBeInTheDocument();
    expect(screen.getByText("9", { selector: "dd" })).toBeInTheDocument();
    expect(screen.getByText("04", { selector: "dd" })).toBeInTheDocument();
  });
});
