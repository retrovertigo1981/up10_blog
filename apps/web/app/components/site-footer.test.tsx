import { render, screen } from "@testing-library/react";
import { MemoryRouter } from "react-router";
import { describe, expect, it } from "vitest";

import { SiteFooter } from "./site-footer";

describe("SiteFooter", () => {
  it("incluye la firma de la agencia junto a los legales", () => {
    render(
      <MemoryRouter>
        <SiteFooter />
      </MemoryRouter>,
    );

    const footer = screen.getByRole("contentinfo");

    expect(footer).toHaveTextContent("Desarrollado por Hexagono 8.");
    expect(screen.getByRole("link", { name: /hexagono 8/i })).toHaveAttribute(
      "href",
      "https://hexagono8.vercel.app/",
    );
    expect(screen.getByRole("link", { name: "Privacidad" })).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Términos" })).toBeInTheDocument();
  });
});
