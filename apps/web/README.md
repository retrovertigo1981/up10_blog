# @up10/web

Frontend de UP10.CL: React Router (framework mode), React 19, TypeScript, Tailwind CSS v4 y Vite.

## Requisitos

- Node.js ≥ 22
- pnpm 12+

## Comandos

Desde la raíz del monorepo:

```bash
pnpm install          # instala todo el workspace
pnpm dev              # servidor de desarrollo en http://localhost:5173
pnpm build            # build + prerender en build/client
pnpm typecheck        # typegen de React Router + tsc
pnpm lint
pnpm test             # Vitest
pnpm test:e2e         # Playwright (requiere: pnpm exec playwright install chromium)
```

## Estructura

```
app/
├── components/       # componentes compartidos
├── lib/              # utilidades y cliente de API
├── routes/           # rutas (file-based)
├── styles/           # fuentes y CSS base
├── app.css           # tokens de Tailwind (@theme)
├── root.tsx          # layout raíz
└── routes.ts         # configuración de rutas
```

## Entorno

Copiar `.env.example` a `.env` y ajustar:

| Variable            | Uso                                                                                         |
| ------------------- | ------------------------------------------------------------------------------------------- |
| `VITE_API_URL`      | Base de la API de WordPress (`/wp-json/up10/v1`)                                            |
| `VITE_SITE_URL`     | URL pública para canonical, OG, sitemap y RSS                                               |
| `VITE_USE_MOCKS`    | `true` usa fixtures locales; `false` usa la API                                             |
| `VITE_LIVE_CONTENT` | `true` refresca los datos en el navegador tras el prerender; `false` sirve el HTML estático |

La grilla de Instagram usa los datos iniciales de `/home` y consulta `/instagram`
al montar (`refetchOnMount: "always"`), cada cinco minutos y al recuperar el
foco. Si la consulta falla, conserva las publicaciones que ya estaban
renderizadas. Cada tarjeta usa ratio 3:4 y la imagen completa: se desactiva el
`srcset` porque WordPress mezcla recortes con tamaños proporcionales.

La marquesina de marcas también usa el WebP completo de cada logo (340×144),
no el `srcset`, para evitar el thumbnail recortado `150×144` que cortaba los
logos en algunas pantallas.

El **Ranking UP10** vive en `/top10`: lista propia con portada, artistas,
posición anterior, movimiento, semanas, peak y enlace a Spotify. Consulta la
API al montar y cada cinco minutos; no reproduce audio. El embed de la playlist
se mantiene en la portada.

## Despliegue

El build prerenderiza las rutas de contenido, genera `__spa-fallback.html` para
las rutas que se resuelven en el cliente y escribe `sitemap.xml`, `rss.xml` y
`robots.txt`. Los archivos estáticos quedan en `build/client`. En Hostinger se
publican en `public_html`.

`apps/web/public/.htaccess` se copia automáticamente a `build/client/.htaccess`.
Ese archivo define el fallback SPA hacia `__spa-fallback.html`, las cabeceras de
seguridad (`HSTS`, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`
y `Permissions-Policy`) y `no-cache` para HTML. Al desplegar en Hostinger hay que
subir también ese `.htaccess`; Vercel lo ignora porque usa `vercel.json`.

El `up10.cl` actual todavía apunta al sitio WordPress anterior. No reemplazar su
`public_html` hasta que el contenido y el lanzamiento estén aprobados.

### Demo en Vercel

`vercel.json` fuerza un despliegue estático (sin funciones) y reescribe las
rutas no prerenderizadas a `__spa-fallback.html`. El build deja el HTML y los
metadatos de cada nota para SEO, y `clientLoader.hydrate` vuelve a pedir los
datos al CMS en el navegador para que el cliente vea cambios sin rebuild
(`VITE_LIVE_CONTENT=true`, valor por defecto). En el build final se puede poner
`VITE_LIVE_CONTENT=false` para servir el HTML prerenderizado sin refresco
inicial; los cambios de contenido llegan con el rebuild que dispara WordPress.

Configura `VITE_SITE_URL` en Vercel con la URL del despliegue (por ejemplo
`https://up10-blog.vercel.app`) y en Hostinger con `https://up10.cl`, para que
canonical, OG, sitemap y RSS apunten al dominio correcto.

## Notas

- El export de Figma es solo referencia visual; no se reutiliza su código.
- Las tipografías Integral CF se cargan desde `public/fonts/` (ver README allí).
- Las spec y el plan viven en `docs/`, `specs/` y `adr/`.
- Deuda registrada en `specs/03-sistema-de-componentes.md` §7: el formato
  `reportaje` aún no tiene enlace ni listado en el frontend.
