import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";

import { YouTubeLite } from "./youtube-lite";

describe("YouTubeLite", () => {
  it("usa la miniatura del episodio y carga el iframe solo al hacer clic", async () => {
    const user = userEvent.setup();

    const { container } = render(
      <YouTubeLite
        id="M7lc1UVf-VE"
        title="Episodio de prueba"
        poster={{
          src: "https://images.example.test/podcast.jpg",
          width: 1280,
          height: 720,
          alt: "Miniatura del episodio",
          srcset: "",
        }}
      />,
    );

    expect(container.querySelector("img")).toHaveAttribute(
      "src",
      "https://images.example.test/podcast.jpg",
    );
    expect(container.querySelector("iframe")).not.toBeInTheDocument();

    await user.click(screen.getByRole("button", { name: "Reproducir video: Episodio de prueba" }));

    const iframe = container.querySelector("iframe");
    expect(iframe).toBeInTheDocument();
    expect(iframe).toHaveAttribute(
      "src",
      "https://www.youtube-nocookie.com/embed/M7lc1UVf-VE?autoplay=1&rel=0",
    );
  });
});
