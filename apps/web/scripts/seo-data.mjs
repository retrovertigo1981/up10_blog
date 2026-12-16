const API_URL = (process.env.VITE_API_URL ?? "https://api.up10.cl/wp-json/up10/v1").replace(
  /\/$/,
  "",
);

const USE_MOCKS = process.env.VITE_USE_MOCKS === "true";

export const SITE_URL = (process.env.VITE_SITE_URL ?? "https://up10.cl").replace(/\/$/, "");

/**
 * Categorías disponibles en los mocks. Mantener en sync con `app/mocks/index.ts`.
 * En modo mocks no se consulta la API real, para que el build sea determinista.
 */
const MOCK_CATEGORY_SLUGS = [
  "actualidad-musical",
  "musica-chilena",
  "musica-internacional",
  "conciertos-festivales",
  "lanzamientos",
  "entrevistas",
  "industria-musical",
  "cultura-entretenimiento",
  "estrenos",
  "estrenos-musica-latina",
  "uncategorized",
];

/**
 * Una nota de los mocks para que la ruta dinámica `/noticias/:slug`
 * quede cubierta por el prerender y el validador de React Router no falle.
 */
const MOCK_POSTS = [
  {
    slug: "cinco-discos-que-marcaron-el-ano-en-chile",
    title: "Cinco discos que marcaron el año en Chile",
    dek: "",
    publishedAt: "2026-11-20T12:00:00.000Z",
    category: { name: "Música chilena" },
    author: { name: "UP10" },
  },
];

const MOCK_PODCAST = [
  {
    slug: "como-se-construye-una-escena-productores-sellos-y-autogestion",
    title: "Cómo se construye una escena: productores, sellos y autogestión",
    publishedAt: "2026-12-10T15:00:00.000Z",
  },
];

const MOCK_PAGES = ["nosotros", "unplugged", "podcast", "awards"].map((slug) => ({
  slug,
  title: slug,
  seo: { noindex: false },
}));

export const INSTITUTIONAL_PATHS = [
  "nosotros",
  "unplugged",
  "podcast",
  "awards",
  "contacto",
  "privacidad",
  "terminos",
];

async function getJson(path) {
  const response = await fetch(`${API_URL}${path}`, {
    headers: { Accept: "application/json" },
  });

  if (!response.ok) {
    throw new Error(`API ${response.status}: ${path}`);
  }

  return response.json();
}

async function getAllPosts() {
  const posts = [];
  let page = 1;
  let totalPages;

  do {
    const payload = await getJson(`/posts?perPage=24&page=${page}`);
    posts.push(...(payload.data ?? []));
    totalPages = payload.meta?.pagination?.totalPages ?? 1;
    page += 1;
  } while (page <= totalPages && page <= 20);

  return posts;
}

async function getPage(slug) {
  try {
    const payload = await getJson(`/pages/${slug}`);
    return payload.data ?? null;
  } catch {
    return null;
  }
}

async function getPodcastEpisodes() {
  try {
    const payload = await getJson("/podcast?perPage=100");
    return payload.data ?? [];
  } catch {
    // Si el plugin aún no expone /podcast, el build sigue con las rutas base.
    return [];
  }
}

export async function getSeoData() {
  if (USE_MOCKS) {
    return {
      posts: MOCK_POSTS,
      categories: MOCK_CATEGORY_SLUGS.map((slug, index) => ({ id: index + 1, slug })),
      events: [],
      podcast: MOCK_PODCAST,
      pages: MOCK_PAGES,
      siteUrl: SITE_URL,
    };
  }

  const [posts, categories, events, podcast, pages] = await Promise.all([
    getAllPosts(),
    getJson("/categories"),
    getJson("/events?scope=all"),
    getPodcastEpisodes(),
    Promise.all(INSTITUTIONAL_PATHS.map(getPage)),
  ]);

  return {
    posts,
    categories: categories.data ?? [],
    events: events.data ?? [],
    podcast,
    pages: pages.filter(Boolean),
    siteUrl: SITE_URL,
  };
}

export function getPrerenderPaths(data) {
  const podcastPaths =
    data.podcast.length > 0
      ? data.podcast.map((episode) => `/podcast/${episode.slug}`)
      : // Ruta de relleno: mantiene prerenderizable la ruta dinámica aunque aún no haya episodios.
        ["/podcast/sin-episodios"];

  const eventPaths =
    data.events.length > 0
      ? data.events.map((event) => `/eventos/${event.slug}`)
      : // Ruta de relleno equivalente para eventos.
        ["/eventos/sin-eventos"];

  const paths = [
    "/",
    "/noticias",
    "/top10",
    "/entrevistas",
    "/eventos",
    "/buscar",
    "/styleguide",
    ...INSTITUTIONAL_PATHS.map((slug) => `/${slug}`),
    ...data.categories.map((category) => `/categoria/${category.slug}`),
    ...data.posts.map((post) => `/noticias/${post.slug}`),
    ...eventPaths,
    ...podcastPaths,
  ];

  return [...new Set(paths)];
}
