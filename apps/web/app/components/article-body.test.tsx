import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";

import { ArticleBody } from "./article-body";

describe("ArticleBody", () => {
  it("conserva tablas Gutenberg con encabezados, celdas, enlaces y atributos", () => {
    const html = `
      <figure class="wp-block-table">
        <table class="has-fixed-layout">
          <thead>
            <tr><th>Artista</th><th>Fecha</th><th>Entradas</th></tr>
          </thead>
          <tbody>
            <tr>
              <td><strong>Boy Harsher</strong></td>
              <td>10 de marzo</td>
              <td><a href="https://www.passline.com/eventos/boy-harsher-sala-metronomo">Passline</a></td>
            </tr>
            <tr>
              <td colspan="2">Lola Young</td>
              <td>Puntoticket</td>
            </tr>
          </tbody>
        </table>
        <figcaption>Calendario oficial de sideshows</figcaption>
      </figure>
    `;

    const { container } = render(<ArticleBody html={html} />);
    const table = container.querySelector("figure.wp-block-table table.has-fixed-layout");

    expect(table).toBeInTheDocument();
    expect(container.querySelectorAll("thead th")).toHaveLength(3);
    expect(container.querySelectorAll("tbody tr")).toHaveLength(2);
    expect(container.querySelector("td[colspan='2']")).toHaveTextContent("Lola Young");
    expect(screen.getByRole("link", { name: "Passline" })).toHaveAttribute(
      "href",
      "https://www.passline.com/eventos/boy-harsher-sala-metronomo",
    );
    expect(screen.getByText("Calendario oficial de sideshows")).toBeInTheDocument();
  });

  it("conserva listas anidadas, citas, código y botones de Gutenberg", () => {
    const html = `
      <ul class="wp-block-list">
        <li><strong>Preventa:</strong> lunes 14 de diciembre</li>
        <li>Venta general
          <ul><li>Miércoles 16</li></ul>
        </li>
      </ul>
      <blockquote><p>La música merece una presentación a la altura.</p><cite>UP10</cite></blockquote>
      <pre><code>const up10 = "música";</code></pre>
      <div class="wp-block-button"><a class="wp-block-button__link" href="/podcast">Escuchar podcast</a></div>
    `;

    const { container } = render(<ArticleBody html={html} />);

    expect(container.querySelector("ul.wp-block-list")).toBeInTheDocument();
    expect(container.querySelector("ul ul")).toBeInTheDocument();
    expect(container.querySelector("blockquote cite")).toHaveTextContent("UP10");
    expect(container.querySelector("pre code")).toHaveTextContent('const up10 = "música";');
    expect(container.querySelector(".wp-block-button__link")).toHaveTextContent("Escuchar podcast");
  });
});
