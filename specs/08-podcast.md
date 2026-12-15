# Spec 08 — Podcast

> **Estado:** implementado (15/12/2026)
> **Alcance:** ingreso manual de episodios desde WordPress; reproducción con video de YouTube
> **Modalidad:** Opción A — galería + modal + página propia por episodio
> **Sync futuro:** documentado en `docs/plan-integraciones-podcast-youtube.md` (no implementado)

---

## 1. Objetivo

Publicar los episodios de **UP10 Podcast** sin exigir al equipo editorial más datos de los necesarios. El cliente y su equipo graban, cubren eventos y escriben notas: la carga de un episodio debe resolverse con título, link de YouTube y, si quieren, una bajada/descripción. Todo lo demás es opcional.

La experiencia usa los elementos visuales de UP10 (paleta `cream`, `wine`, `paper`, `ink`; Anton para titulares; `YouTubeLite`; tarjetas con radio 10 px) y mantiene tres puntos de entrada:

1. **`/podcast`**: galería de episodios con portada de la página institucional.
2. **Modal** en la galería (`?episodio={slug}`): detalle y reproducción sin salir del blog.
3. **`/podcast/{slug}`**: página propia prerenderizable para SEO, Open Graph y compartir.

---

## 2. Modelo de contenido

### 2.1 CPT `podcast_episode`

Privado para el frontend de WordPress (`public: false`), visible en el admin (`show_ui`), expuesto por la API propia de UP10.

| Campo              | Nombre           | Tipo                | Obligatorio | Notas                                                                          |
| ------------------ | ---------------- | ------------------- | ----------- | ------------------------------------------------------------------------------ |
| Título             | `title`          | nativo              | Sí          | Titular del episodio                                                           |
| Slug               | `slug`           | nativo              | Sí          | URL `/podcast/{slug}`                                                          |
| Descripción        | `content`        | editor              | No          | Descripción larga del episodio                                                 |
| Imagen destacada   | `featured_media` | nativo              | No          | 16:9. Si falta, se usa el thumbnail de YouTube                                 |
| Bajada             | `dek`            | textarea            | No          | Si falta, se deriva del contenido                                              |
| Video de YouTube   | `video_url`      | url                 | Sí          | Se extrae el ID para el embed                                                  |
| Número de episodio | `episode_number` | number              | No          | Se muestra como `EP. 01`                                                       |
| Temporada          | `season`         | number              | No          | Se muestra como `T1`                                                           |
| Duración           | `duration`       | text                | No          | `mm:ss` o `hh:mm:ss`; se normaliza y se calcula `durationIso`                  |
| Invitados          | `guests`         | repeater            | No          | Máx. 6. Solo `name` es obligatorio; `role`, `bio`, `image`, `url` opcionales   |
| Notas relacionadas | `related`        | relationship → post | No          | Máx. 3. Si falta, se sugieren las últimas 3 notas                              |
| SEO                | `seo`            | group               | No          | `seo_title`, `seo_description`, `seo_og_image`, `seo_canonical`, `seo_noindex` |

Metadatos internos (no se editan en el formulario):

| Meta               | Valor                                             | Uso                                           |
| ------------------ | ------------------------------------------------- | --------------------------------------------- |
| `youtube_video_id` | ID derivado de `video_url`                        | Clave para el sync futuro y columna del admin |
| `source`           | `manual` por defecto; `youtube` en el sync futuro | Distingue episodios manuales de sincronizados |

Reglas:

- Un episodio sin un ID de YouTube válido no aparece en la galería, en la portada ni en el detalle. El endpoint de detalle responde `500 missing_video` si se publicó sin video válido.
- La imagen destacada es opcional: si falta, `thumbnail` usa `https://i.ytimg.com/vi/{id}/hqdefault.jpg`.
- El orden de la galería es por fecha de publicación descendente.
- El guardado en admin actualiza `youtube_video_id` y deja `source = manual` si estaba vacío.

### 2.2 Campos del admin

Grupo SCF **Episodio de podcast — UP10** en `includes/fields.php`:

- Link de YouTube (requerido).
- Bajada (opcional).
- Número de episodio, temporada y duración en una fila.
- Invitados (repeater opcional).
- Notas relacionadas (opcional).
- Pestaña SEO opcional con el mismo patrón del artículo.

El listado del admin muestra columnas de miniatura, episodio/temporada, duración y link al video de YouTube.

---

## 3. API

Base: `/wp-json/up10/v1`. Contrato completo en `specs/02-contrato-api.md`.

### 3.1 `GET /podcast`

Lista de episodios publicados, con video válido, ordenados por fecha descendente.

| Parámetro | Tipo | Default | Regla    |
| --------- | ---- | ------- | -------- |
| `page`    | int  | 1       | —        |
| `perPage` | int  | 24      | Máx. 100 |

Devuelve `PodcastEpisodeSummary[]` con `meta.pagination`.

```ts
type PodcastEpisodeSummary = {
  id: number;
  slug: string;
  title: string;
  dek: string;
  episodeNumber: number | null;
  season: number | null;
  publishedAt: string;
  duration: string;
  durationSeconds: number | null;
  durationIso: string;
  thumbnail: Image;
  video: { provider: "youtube"; id: string };
  guests: PodcastGuest[];
  source: "manual" | "youtube";
};
```

### 3.2 `GET /podcast/{slug}`

Devuelve `PodcastEpisode`:

```ts
type PodcastEpisode = PodcastEpisodeSummary & {
  descriptionHtml: string;
  guests: PodcastGuest[];
  related: PostSummary[];
  seo: Seo;
  updatedAt: string;
};
```

`404 not_found` si no existe o no está publicado. `500 missing_video` si no tiene un video de YouTube válido.

### 3.3 `GET /home`

Agrega `latestPodcastEpisode: PodcastEpisodeSummary | null`. Se usa para que la tarjeta de Podcast en la portada muestre “Nuevo episodio” y el título del último episodio cuando exista; Awards sigue en “Próximamente”.

### 3.4 Helpers

En `includes/podcast.php` (funciones puras, con test):

- `up10_youtube_video_id( $url )`: acepta `watch?v=`, `youtu.be/`, `/embed/`, `/shorts/`, `/live/`, `music.youtube.com`, parámetros extra e ID directo.
- `up10_parse_podcast_duration( $duration )`: `mm:ss` o `hh:mm:ss` → segundos.
- `up10_format_podcast_duration( $seconds )`: `m:ss` o `h:mm:ss`.
- `up10_podcast_duration_iso( $seconds )`: `PT#H#M#S` para JSON-LD.
- `up10_podcast_youtube_image( $video_id, $alt )`: miniatura de respaldo.

---

## 4. Frontend

### 4.1 `/podcast`

- Hero desde `GET /pages/podcast` (título, bajada e imagen si está configurada), con fallback institucional `UP10 Podcast`.
- Con episodios: grilla de tarjetas de 3 columnas en desktop, 2 en tablet, 1 en móvil. Cada tarjeta muestra miniatura 16:9, badge de episodio, botón de play visual, metadatos (`EP.`, temporada, duración), título, bajada, invitados y fecha.
- Vacío: si la página tiene cuerpo, se muestra como hasta ahora (estado “Próximamente”); si no, se usa `ComingSoon variant="card"` con CTA al canal de YouTube.
- JSON-LD: `PodcastSeries` con `hasPart` de los primeros episodios.
- CTA “Ver canal en YouTube”.

### 4.2 Modal (`PodcastEpisodeModal`)

- Se abre al hacer clic normal en una tarjeta. La URL cambia a `/podcast?episodio={slug}` con push de historial: el botón atrás cierra el modal.
- Los clics con modificador (Ctrl/Cmd/Shift/Alt o botón central) siguen el enlace normal a `/podcast/{slug}` para abrir en otra pestaña.
- `<dialog>` nativo con `showModal()`: foco atrapado, `Esc` cierra, clic en backdrop cierra, header sticky con botón X.
- En móvil se muestra a pantalla completa con scroll interno; en desktop es un panel centrado de hasta 980 px.
- `body` bloqueado mientras está abierto (CSS `body:has(dialog[open])` + control de Lenis).
- El iframe de YouTube **no se carga hasta pulsar play** (`YouTubeLite`, `youtube-nocookie.com`); al cerrar el modal el componente se desmonta y el audio se detiene.
- El detalle completo se obtiene con `GET /podcast/{slug}` mediante TanStack Query; mientras carga se muestran los datos del resumen y un estado breve.
- El modal incluye “Ver página del episodio →” y compartir.
- `shouldRevalidate` evita recargar la galería cuando solo cambia `episodio`.

### 4.3 `/podcast/{slug}`

- Página completa prerenderizable con breadcrumb Inicio → Podcast → Episodio.
- Cabecera con metadatos, título y bajada; `YouTubeLite`; descripción; invitados con foto/bio/link; compartir; relacionadas.
- `404` si el episodio no existe.
- JSON-LD `PodcastEpisode` (episodio, temporada, duración ISO, `partOfSeries`, `VideoObject` con `embedUrl`, invitados como `Person`) y `BreadcrumbList`.
- Meta tags con `seo.title`, `seo.description`, imagen OG (o thumbnail de YouTube), canonical y `noindex` si aplica.

### 4.4 Portada

`ProjectCards` recibe `latestPodcastEpisode`:

- Podcast con episodios: badge “Nuevo episodio”, título del último episodio y CTA “Ver episodios →”.
- Podcast sin episodios o Awards: badge “Próximamente” y CTA “Conocer más →”.

---

## 5. SEO, prerender y datos

- `scripts/seo-data.mjs` consulta `GET /podcast?perPage=100` (si falla, sigue con las rutas base) y agrega `/podcast/{slug}` a las rutas de prerender.
- En modo mocks incluye un episodio de ejemplo para cubrir la ruta dinámica.
- `scripts/generate-seo.mjs` agrega los episodios al `sitemap.xml` con `lastmod = publishedAt`.
- `/podcast` ya forma parte de las rutas institucionales prerenderizadas.
- Mocks: `mockPodcastEpisodes`, `mockPodcastSummaries` y `mockHome.latestPodcastEpisode` en `apps/web/app/mocks/index.ts`; `createMockApi()` implementa `podcast()` y `podcastEpisode(slug)`.

---

## 6. Flujo editorial manual

1. En WordPress, ir a **Podcast → Nuevo episodio**.
2. Escribir el título.
3. Pegar el link de YouTube.
4. Opcional: agregar bajada, descripción (editor), número/temporada/duración, invitados, imagen destacada y notas relacionadas.
5. Publicar. El episodio aparece en `/podcast`; en la siguiente carga de la API el frontend lo muestra con `VITE_LIVE_CONTENT=true` (para HTML/OG/Sitemap estáticos hace falta rebuild; ver `docs/HANDOFF.md`).

---

## 7. Tests

- PHP: `apps/cms/plugin/up10-core/tests/podcast.php` cubre YouTube ID, duración en segundos, formato visible, ISO 8601 y miniatura de respaldo. Se ejecuta con `pnpm test:php`.
- Frontend: `app/lib/podcast.test.ts`, `app/components/podcast-episode-card.test.tsx` y `app/components/youtube-lite.test.tsx`.
- Comandos: `pnpm --filter @up10/web typecheck`, `lint`, `test`, `build`.
