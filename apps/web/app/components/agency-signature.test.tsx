import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";

import { AgencySignature } from "./agency-signature";

describe("AgencySignature", () => {
  it("enlaza la firma de la agencia en una pestaña nueva", () => {
    render(<AgencySignature />);

    const link = screen.getByRole("link", { name: /hexagono 8/i });

    expect(link).toHaveAttribute("href", "https://hexagono8.vercel.app/");
    expect(link).toHaveAttribute("target", "_blank");
    expect(link).toHaveAttribute("rel", "noopener noreferrer");
  });

  it("muestra el texto de firma con el punto final", () => {
    const { container } = render(<AgencySignature />);

    expect(container.textContent).toContain("Desarrollado por Hexagono 8.");
  });
});
