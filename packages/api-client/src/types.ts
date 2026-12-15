/**
 * Tipos del contrato de API.
 * Fuente de verdad: docs/specs/02-contrato-api.md
 */

export type ImageFocalPoint = "center" | "top" | "bottom" | "left" | "right";

export type Image = {
  src: string;
  width: number;
  height: number;
  alt: string;
  srcset: string;
  credit?: string;
  /** Punto de recorte para que la misma foto funcione en hero y bento. */
  focalPoint?: ImageFocalPoint;
  /** MIME real del archivo original (para OG y compatibilidad). */
  mimeType?: string;
  /** Versión WebP generada por WordPress, si existe. */
  webp?: {
    src: string;
    srcset: string;
  };
};

export type Author = {
  id: number;
  name: string;
  slug: string;
  bio?: string;
  avatar?: Image;
};

export type Category = {
  id: number;
  name: string;
  slug: string;
  count?: number;
};

export type ContentType = "noticia" | "entrevista" | "reportaje";

/** Etiqueta editorial curada: última hora, espectáculo, moda, etc. */
export type EditorialTag = {
  id: number;
  name: string;
  slug: string;
};

export type Seo = {
  title: string;
  description: string;
  ogImage?: Image;
  canonical?: string;
  noindex: boolean;
};

export type Pagination = {
  page: number;
  perPage: number;
  total: number;
  totalPages: number;
};

export type PostSummary = {
  id: number;
  slug: string;
  title: string;
  dek?: string;
  cover: Image;
  category: Category;
  tipo: ContentType;
  author: Author;
  publishedAt: string;
  readingTime: number;
  isFeatured: boolean;
  /** Etiquetas editoriales curadas. */
  signals: EditorialTag[];
  /** Deriva de la señal `ultima-hora`; se prioriza en el hero. */
  isBreaking: boolean;
};

export type Post = PostSummary & {
  html: string;
  gallery: Image[];
  video?: { provider: "youtube"; id: string };
  tags: string[];
  related: PostSummary[];
  seo: Seo;
  updatedAt: string;
};

export type EventSummary = {
  id: number;
  slug: string;
  title: string;
  date: string;
  time: string;
  venue: string;
  city: string;
  image: Image;
  ticketUrl?: string;
  status: "upcoming" | "past";
};

export type Event = EventSummary & {
  lineup: { name: string; url?: string }[];
  descriptionHtml: string;
  seo: Seo;
};

export type TrackMovement = "up" | "down" | "same" | "new" | "reentry";

export type Track = {
  position: number;
  /** Posición en el snapshot anterior; null si es nueva o reingreso. */
  previousPosition?: number | null;
  movement: TrackMovement;
  isNew: boolean;
  isReentry?: boolean;
  weeksOnChart?: number;
  peakPosition?: number;
  weeksAtNo1?: number;
  title: string;
  artist: string;
  cover: Image;
  spotifyUrl: string;
  source: "spotify" | "manual";
};

export type Partner = {
  id: number;
  name: string;
  logo?: Image;
  url?: string;
};

export type Stat = {
  id: number;
  label: string;
  /** Versión corta para la barra compacta. */
  shortLabel?: string;
  value: number;
  prefix?: string;
  suffix?: string;
  /** "plain" evita el separador de miles, por ejemplo para un año. */
  format?: "number" | "plain";
  /** Si es false, la cifra se muestra fija desde el primer render. Default: true. */
  animated?: boolean;
};

export type Plan = {
  id: number;
  name: string;
  /** `null` mientras el cliente no active la publicación de precios. */
  price: number | null;
  currency: string;
  priceNote?: string;
  description: string;
  features: string[];
  featured: boolean;
  ctaLabel?: string;
  ctaUrl?: string;
  image?: Image | null;
};

export type InstagramPost = {
  id: string;
  image: Image;
  caption?: string;
  permalink: string;
  type: "image" | "carousel" | "video";
  publishedAt: string;
};

export type Page = {
  slug: string;
  title: string;
  hero: { title: string; subtitle?: string; image?: Image };
  html: string;
  seo: Seo;
};

export type PodcastGuest = {
  name: string;
  role?: string;
  bio?: string;
  image?: Image | null;
  url?: string;
};

export type PodcastEpisodeSummary = {
  id: number;
  slug: string;
  title: string;
  dek: string;
  episodeNumber: number | null;
  season: number | null;
  publishedAt: string;
  /** Duración visible, por ejemplo `42:10` o `1:02:03`. */
  duration: string;
  durationSeconds: number | null;
  /** Duración ISO 8601 para JSON-LD, por ejemplo `PT42M10S`. */
  durationIso: string;
  thumbnail: Image;
  video: { provider: "youtube"; id: string };
  guests: PodcastGuest[];
  source: "manual" | "youtube";
};

export type PodcastEpisode = PodcastEpisodeSummary & {
  descriptionHtml: string;
  guests: PodcastGuest[];
  related: PostSummary[];
  seo: Seo;
  updatedAt: string;
};

export type HomePayload = {
  /** Las 3 noticias más recientes, en orden. */
  hero: PostSummary[];
  /** Las 10 más recientes; las 3 primeras son el hero. */
  latest: PostSummary[];
  interviews: PostSummary[];
  events: EventSummary[];
  top10: Track[];
  instagram: InstagramPost[];
  stats: Stat[];
  partners: Partner[];
  unplugged: Page | null;
  projects: Page[];
  /** Último episodio de podcast; null mientras no haya episodios publicados. */
  latestPodcastEpisode: PodcastEpisodeSummary | null;
};

export type PodcastListQuery = {
  page?: number;
  perPage?: number;
};

export type PostListQuery = {
  page?: number;
  perPage?: number;
  category?: string;
  tipo?: ContentType;
  tag?: string;
  /** Filtra por etiqueta editorial, por ejemplo `ultima-hora`. */
  signal?: string;
  exclude?: number[];
  orderBy?: "date" | "title";
  order?: "asc" | "desc";
};

export type EventListQuery = {
  scope?: "upcoming" | "past" | "all";
  page?: number;
  perPage?: number;
};

export type SearchQuery = {
  q: string;
  page?: number;
  perPage?: number;
};

export type NewsletterPayload = {
  email: string;
  consent: boolean;
  source?: string;
  website?: string;
};

export type NewsletterIssueItem = {
  id: number;
  slug: string;
  title: string;
  dek: string;
  url: string;
  cover?: Image | null;
  category?: {
    id?: number;
    name?: string;
    slug?: string;
    count?: number;
  } | null;
  tipo?: string;
  publishedAt?: string;
  reason?: string;
  position?: number;
};

export type NewsletterIssue = {
  number: number;
  status: string;
  subject: string;
  preheader: string;
  period: {
    start: number;
    end: number;
  };
  sentAt: number;
  recipients: number;
  items: NewsletterIssueItem[];
  html: string;
};
