import type { Image } from "@up10/api-client";
import type { MetaDescriptor } from "react-router";

import { siteUrl } from "./api";

export const SITE_NAME = "UP10";
export const DEFAULT_DESCRIPTION =
  "Revista musical, productora de eventos y plataforma de contenido sobre música chilena y latinoamericana.";

export const defaultOgImage = `${siteUrl}/brand/og-default.jpg`;
export const siteLogoUrl = `${siteUrl}/icon-512.png`;

export type SeoImage = {
  src: string;
  width: number;
  height: number;
  alt: string;
  mimeType?: string;
};

export const defaultOgImageData: SeoImage = {
  src: defaultOgImage,
  width: 1200,
  height: 630,
  alt: "UP10 — Más música, menos problemas.",
  mimeType: "image/jpeg",
};

export function imageMimeType(image: Pick<Image, "src" | "mimeType">) {
  if (image.mimeType) {
    return image.mimeType;
  }

  const clean = image.src.split("?")[0].toLowerCase();

  if (clean.endsWith(".png")) return "image/png";
  if (clean.endsWith(".webp")) return "image/webp";
  if (clean.endsWith(".gif")) return "image/gif";
  if (clean.endsWith(".svg")) return "image/svg+xml";

  return "image/jpeg";
}

function absolutePath(path: string) {
  if (/^https?:\/\//i.test(path)) return path;
  if (path === "/" || path === "") return siteUrl;

  return `${siteUrl}${path.startsWith("/") ? path : `/${path}`}`;
}

export type PageMetaInput = {
  /** Título editorial sin el sufijo " — UP10". */
  title: string;
  description: string;
  /** Ruta relativa para construir el canonical, por ejemplo "/noticias/slug". */
  path?: string;
  /** Canonical absoluto que reemplaza a `path` cuando el CMS lo define. */
  canonical?: string;
  image?: SeoImage | Image | null;
  type?: "website" | "article";
  noindex?: boolean;
  /** Desactiva el sufijo " — UP10" si el título ya lo incluye. */
  siteNameSuffix?: boolean;
  publishedTime?: string;
  modifiedTime?: string;
  section?: string;
  author?: string;
};

/**
 * Construye el bloque completo de metadatos por plantilla:
 * title, description, canonical, Open Graph, Twitter y article opcional.
 */
export function pageMeta({
  title,
  description,
  path,
  canonical,
  image,
  type = "website",
  noindex = false,
  siteNameSuffix = true,
  publishedTime,
  modifiedTime,
  section,
  author,
}: PageMetaInput): MetaDescriptor[] {
  const documentTitle = siteNameSuffix ? `${title} — ${SITE_NAME}` : title;
  const shareTitle = title;
  const finalDescription = description.trim() || DEFAULT_DESCRIPTION;
  const resolvedCanonical = canonical || (path ? absolutePath(path) : null);
  const ogImage: SeoImage = image
    ? {
        src: absolutePath(image.src),
        width: image.width,
        height: image.height,
        alt: image.alt,
        mimeType: "mimeType" in image ? image.mimeType : undefined,
      }
    : defaultOgImageData;

  const meta: MetaDescriptor[] = [
    { title: documentTitle },
    { name: "description", content: finalDescription },
    { property: "og:type", content: type },
    { property: "og:site_name", content: SITE_NAME },
    { property: "og:locale", content: "es_CL" },
    { property: "og:title", content: shareTitle },
    { property: "og:description", content: finalDescription },
    ...(resolvedCanonical ? [{ property: "og:url", content: resolvedCanonical }] : []),
    { property: "og:image", content: ogImage.src },
    { property: "og:image:width", content: String(ogImage.width) },
    { property: "og:image:height", content: String(ogImage.height) },
    { property: "og:image:type", content: imageMimeType(ogImage) },
    { property: "og:image:alt", content: ogImage.alt },
    { name: "twitter:card", content: "summary_large_image" },
    { name: "twitter:title", content: shareTitle },
    { name: "twitter:description", content: finalDescription },
    { name: "twitter:image", content: ogImage.src },
    { name: "twitter:image:alt", content: ogImage.alt },
  ];

  if (type === "article") {
    if (publishedTime) {
      meta.push({ property: "article:published_time", content: publishedTime });
    }

    if (modifiedTime) {
      meta.push({ property: "article:modified_time", content: modifiedTime });
    }

    if (section) {
      meta.push({ property: "article:section", content: section });
    }

    if (author) {
      meta.push({ property: "article:author", content: author });
    }
  }

  if (noindex) {
    meta.push({ name: "robots", content: "noindex" });
  }

  if (resolvedCanonical) {
    meta.push({ tagName: "link", rel: "canonical", href: resolvedCanonical });
  }

  return meta;
}
