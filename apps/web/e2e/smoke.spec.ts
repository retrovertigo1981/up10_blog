import { expect, test } from "@playwright/test";
import type { Page } from "@playwright/test";

async function gotoHome(page: Page) {
  // Evita que la intro cinematográfica bloquee la interacción en cada prueba.
  await page.addInitScript(() => {
    try {
      window.localStorage.setItem("up10:intro:v1", "1");
    } catch {
      /* Sin almacenamiento: la prueba sigue con la intro visible. */
    }
  });
  await page.goto("/");
  await page.waitForSelector("html[data-hydrated]");
}

test("la portada carga y muestra el titular principal", async ({ page }) => {
  await gotoHome(page);

  await expect(page).toHaveTitle(/UP10/);
  await expect(page.getByRole("heading", { level: 1 })).toBeAttached();
  await expect(page.getByRole("heading", { level: 2 }).first()).toBeVisible();
  await expect(page.locator('nav[aria-label="Navegación principal"]')).toBeAttached();
});

test("el enlace de salto apunta al contenido", async ({ page }) => {
  await gotoHome(page);

  const skipLink = page.getByRole("link", { name: "Saltar al contenido" });
  await expect(skipLink).toHaveAttribute("href", "#contenido");
});

test("la portada muestra las secciones principales", async ({ page }) => {
  await gotoHome(page);

  for (const heading of ["LO ÚLTIMO", "UP10 PLAYLIST", "ENTREVISTAS", "INSTAGRAM"]) {
    await expect(page.getByRole("heading", { name: heading })).toBeVisible();
  }

  await expect(page.getByRole("heading", { name: "Suscríbete al universo up10" })).toBeAttached();
  await expect(
    page.getByRole("region", { name: "UP10 Podcast" }).locator('img[src="/logo_up10_podcast.png"]'),
  ).toBeAttached();
});

test("la cifra 2018 aparece fija y la noticia de última hora abre el hero", async ({ page }) => {
  await gotoHome(page);

  await expect(page.getByText("2018", { exact: true })).toBeVisible();
  await expect(page.getByText("Última hora").first()).toBeVisible();

  const firstHeroTitle = page
    .getByRole("region", { name: "Noticias destacadas" })
    .locator("h2")
    .first();

  await expect(firstHeroTitle).toHaveCSS("text-transform", "uppercase");

  await expect(page.locator("article").filter({ hasText: "Última hora" })).toHaveCount(0);
});

test("los titulares secundarios usan Anton en caja de oración", async ({ page }) => {
  await gotoHome(page);

  const secondaryTitle = page.locator("article h3").first();

  const styles = await secondaryTitle.evaluate((element) => {
    const computed = getComputedStyle(element);
    return {
      fontFamily: computed.fontFamily,
      textTransform: computed.textTransform,
      fontWeight: computed.fontWeight,
    };
  });

  expect(styles.fontFamily).toContain("Anton");
  expect(styles.textTransform).toBe("none");
  expect(styles.fontWeight).toBe("400");
});

test("con movimiento reducido no se activa Lenis y el contenido sigue visible", async ({
  page,
}) => {
  await page.emulateMedia({ reducedMotion: "reduce" });
  await gotoHome(page);

  await expect(page.locator("html")).not.toHaveClass(/lenis/);
  await expect(page.getByRole("heading", { name: "LO ÚLTIMO" })).toBeVisible();
});

test("el carrusel del hero navega entre las tres noticias", async ({ page }) => {
  await gotoHome(page);

  const region = page.getByRole("region", { name: "Noticias destacadas" });
  await expect(region).toBeVisible();

  const second = page.getByRole("button", { name: /Ir a la noticia 2/ });
  await second.click();
  await expect(second).toHaveAttribute("aria-current", "true");
});

test("los títulos de sección usan Anton", async ({ page }) => {
  await gotoHome(page);

  const heading = page.getByRole("heading", { name: "LO ÚLTIMO" });
  const fontFamily = await heading.evaluate((element) => getComputedStyle(element).fontFamily);

  expect(fontFamily).toContain("Anton");
});

test("la página Nosotros muestra quiénes somos y el CTA de contacto", async ({ page }) => {
  await page.goto("/nosotros");
  await page.waitForSelector("html[data-hydrated]");

  await expect(page.getByRole("heading", { level: 1, name: "¿Quiénes somos?" })).toBeVisible();
  await expect(page.getByRole("heading", { name: "Marcas que confían en nosotros" })).toBeVisible();
  await expect(page.getByRole("heading", { name: "Planes y servicios" })).toBeVisible();

  await expect(page.getByRole("link", { name: /Solicita la propuesta/ })).toHaveAttribute(
    "href",
    "mailto:prensa@up10.cl",
  );
  await expect(page.getByRole("link", { name: /WhatsApp al \+56 9 8817 7778/ })).toHaveAttribute(
    "href",
    "https://wa.me/56988177778",
  );

  const marcas = page.getByRole("region", { name: "Marcas que confían en nosotros" });
  await expect(marcas.locator('img[alt="Warner Music Group"]')).toBeVisible();
  await expect(marcas.locator('img[alt="Premios Musa"]')).toBeVisible();
});

test("la página Contacto envía una solicitud de propuesta por WhatsApp", async ({ page }) => {
  await page.goto("/contacto");
  await page.waitForSelector("html[data-hydrated]");

  await expect(
    page.getByRole("heading", { level: 1, name: "Hablemos de tu próximo proyecto" }),
  ).toBeVisible();
  await expect(page.getByRole("link", { name: "prensa@up10.cl" }).first()).toBeVisible();
  await expect(page.getByRole("link", { name: /\+56 9 8817 7778/ }).first()).toHaveAttribute(
    "href",
    "https://wa.me/56988177778",
  );

  await page.getByRole("button", { name: /Continuar/ }).click();
  await expect(page.getByText("Escribe tu nombre artístico.")).toBeVisible();

  await page.getByLabel("Nombre artístico").fill("La Prueba");
  await page.getByRole("radio", { name: "Artista" }).check({ force: true });
  await page.getByRole("button", { name: /Continuar/ }).click();

  await page
    .getByLabel("Breve descripción")
    .fill("Proyecto musical de prueba con una descripción suficientemente larga.");
  await page.getByLabel("Titular de la noticia").fill("Nuevo single de prueba");
  await page.getByLabel("Link de tu música").fill("open.spotify.com/track/abc");
  await page.getByLabel("Fotografías y/o videos").fill("drive.google.com/drive/folders/abc");
  await page.getByRole("radio", { name: "Solo en UP10" }).check({ force: true });
  await page.getByRole("button", { name: /Continuar/ }).click();

  const future = new Date();
  future.setDate(future.getDate() + 30);
  const date = [
    future.getFullYear(),
    String(future.getMonth() + 1).padStart(2, "0"),
    String(future.getDate()).padStart(2, "0"),
  ].join("-");

  await page.getByLabel(/Fecha ideal de publicación/).fill(date);
  await page.getByLabel(/Acepto el tratamiento/).check({ force: true });

  await page
    .context()
    .route("https://wa.me/**", (route) =>
      route.fulfill({ status: 200, contentType: "text/html", body: "<html>ok</html>" }),
    );

  const popupPromise = page.waitForEvent("popup");
  await page.getByRole("button", { name: /Enviar por WhatsApp/ }).click();
  const popup = await popupPromise;

  await expect.poll(() => popup.url()).toContain("https://wa.me/56988177778");
  expect(decodeURIComponent(popup.url())).toContain("Nombre artístico: La Prueba");
  expect(decodeURIComponent(popup.url())).toContain("Servicio: Artista");

  await expect(page.getByText("Revisa WhatsApp")).toBeVisible();
});

test("la página Ranking UP10 muestra el ranking", async ({ page }) => {
  await page.goto("/top10");
  await page.waitForSelector("html[data-hydrated]");

  await expect(page.getByRole("heading", { level: 1, name: "RANKING UP10" })).toBeVisible();
  await expect(page.locator("ol > li")).toHaveCount(10);
  await expect(page.getByText("Nuevo").first()).toBeVisible();
});

test("el menú se abre y se cierra con teclado", async ({ page }) => {
  await gotoHome(page);

  await page.getByRole("button", { name: "Abrir menú" }).click();

  const dialog = page.getByRole("dialog", { name: "Menú de navegación" });
  await expect(dialog).toBeVisible();
  await expect(dialog.getByRole("link", { name: "Podcast", exact: true })).toBeVisible();

  await page.keyboard.press("Escape");
  await expect(dialog).toBeHidden();
});

test("las tipografías locales cargan", async ({ page }) => {
  await gotoHome(page);

  const loaded = await page.evaluate(async () => {
    await Promise.all([
      document.fonts.load('700 42px "Integral CF"'),
      document.fonts.load('400 80px "Anton"'),
      document.fonts.load('400 18px "Gelasio"'),
    ]);

    return {
      integral: document.fonts.check('700 42px "Integral CF"'),
      anton: document.fonts.check('400 80px "Anton"'),
      gelasio: document.fonts.check('400 18px "Gelasio"'),
    };
  });

  expect(loaded).toEqual({ integral: true, anton: true, gelasio: true });
});

test("la marquesina de marcas muestra los logos", async ({ page }) => {
  await gotoHome(page);

  const section = page.getByRole("region", { name: /Marcas que han confiado en UP10/i });
  await expect(section).toBeVisible();
  await expect(section.locator('img[alt="Warner Music Group"]').first()).toBeVisible();
  await expect(section.locator('img[alt="Premios Musa"]').first()).toBeVisible();
});

test("la marquesina de marcas no genera scroll horizontal", async ({ page }) => {
  await gotoHome(page);

  const hasOverflow = await page.evaluate(
    () => document.documentElement.scrollWidth > window.innerWidth + 1,
  );

  expect(hasOverflow).toBe(false);
});

test("la marquesina se pausa al pasar el mouse", async ({ page }, testInfo) => {
  test.skip(testInfo.project.name !== "chromium", "Solo se prueba en desktop");

  await gotoHome(page);

  const section = page.getByRole("region", { name: /Marcas que han confiado en UP10/i });
  await section.scrollIntoViewIfNeeded();

  // Asegura que el puntero no esté sobre la sección: el header sticky ocupa la
  // parte superior de la ventana.
  await page.mouse.move(720, 8);
  await page.waitForTimeout(300);

  const track = section.locator("[data-marquee-track]").first();

  const before = await track.evaluate((element) => getComputedStyle(element).transform);
  await page.waitForTimeout(600);
  const moving = await track.evaluate((element) => getComputedStyle(element).transform);

  expect(moving).not.toBe(before);

  const box = await section.boundingBox();
  if (!box) throw new Error("La sección de marcas no tiene caja.");

  await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
  await page.waitForTimeout(200);
  const pausedAt = await track.evaluate((element) => getComputedStyle(element).transform);
  await page.waitForTimeout(600);
  const stillPaused = await track.evaluate((element) => getComputedStyle(element).transform);

  expect(stillPaused).toBe(pausedAt);
});
