/**
 * Auditoría SEO post-build sobre los HTML estáticos de apps/web/build/client.
 *
 * Uso:
 *   pnpm --filter @up10/web seo:audit
 *
 * Revisa prerender ↔ sitemap, metadatos, canonical, Open Graph/Twitter, H1,
 * JSON-LD, enlaces internos, iconos y restos de entornos de desarrollo.
 */

import { existsSync } from "node:fs";
import { readdir, readFile } from "node:fs/promises";
import path from "node:path";
import { fileURLToPath } from "node:url";

const WEB_ROOT = path.resolve(fileURLToPath(new URL("..", import.meta.url)));
const BUILD_DIR = path.join(WEB_ROOT, "build", "client");
const SITE_URL = (process.env.VITE_SITE_URL ?? "https://up10.cl").replace(/\/$/, "");

const errors = [];
const warnings = [];

function fail(message) {
  errors.push(message);
}

function warn(message) {
  warnings.push(message);
}

function decodeHtml(value) {
  return String(value)
    .replaceAll("&amp;", "&")
    .replaceAll("&quot;", '"')
    .replaceAll("&#x27;", "'")
    .replaceAll("&#39;", "'")
    .replaceAll("&lt;", "<")
    .replaceAll("&gt;", ">");
}

function normalizeUrl(value) {
  const url = new URL(value);
  const pathname = url.pathname.replace(/\/+$/, "") || "/";
  return `${url.origin}${pathname}${url.search}`;
}

function routeToHtmlFile(route) {
  const clean = route === "/" ? "/" : route.replace(/\/+$/, "");
  return clean === "/"
    ? path.join(BUILD_DIR, "index.html")
    : path.join(BUILD_DIR, clean.slice(1), "index.html");
}

function htmlFileToRoute(file) {
  const relative = path.relative(BUILD_DIR, file).split(path.sep).join("/");
  if (relative === "index.html") return "/";
  return `/${relative.replace(/\/index\.html$/, "")}`;
}

async function walkHtmlFiles(dir) {
  const entries = await readdir(dir, { withFileTypes: true });
  const files = [];

  for (const entry of entries) {
    if (entry.name === "assets" || entry.name === "fonts" || entry.name === "mocks") {
      continue;
    }

    const full = path.join(dir, entry.name);

    if (entry.isDirectory()) {
      files.push(...(await walkHtmlFiles(full)));
    } else if (entry.isFile() && entry.name === "index.html") {
      files.push(full);
    }
  }

  return files;
}

function parseAttributes(tag) {
  const attrs = {};
  for (const match of tag.matchAll(/([a-zA-Z0-9:_-]+)="([^"]*)"/g)) {
    attrs[match[1]] = decodeHtml(match[2]);
  }
  return attrs;
}

function parseHead(html) {
  const meta = new Map();
  const links = [];

  for (const match of html.matchAll(/<meta\b[^>]*>/gi)) {
    const attrs = parseAttributes(match[0]);
    const key = attrs.name
      ? `name:${attrs.name}`
      : attrs.property
        ? `property:${attrs.property}`
        : null;
    if (key && !meta.has(key)) meta.set(key, attrs.content ?? "");
  }

  for (const match of html.matchAll(/<link\b[^>]*>/gi)) {
    links.push(parseAttributes(match[0]));
  }

  return {
    title: decodeHtml(html.match(/<title>([\s\S]*?)<\/title>/i)?.[1] ?? ""),
    meta,
    links,
  };
}

function parseJsonLd(html) {
  const blocks = [];
  for (const match of html.matchAll(
    /<script[^>]*type="application\/ld\+json"[^>]*>([\s\S]*?)<\/script>/gi,
  )) {
    blocks.push(match[1]);
  }
  return blocks;
}

function collectTypes(data, types = new Set()) {
  if (Array.isArray(data)) {
    for (const item of data) collectTypes(item, types);
    return types;
  }
  if (data && typeof data === "object") {
    if (typeof data["@type"] === "string") types.add(data["@type"]);
    for (const value of Object.values(data)) collectTypes(value, types);
  }
  return types;
}

function canonicalMatches(sitemapUrl, canonical) {
  try {
    return normalizeUrl(sitemapUrl) === normalizeUrl(canonical);
  } catch {
    return false;
  }
}

async function readBuildFile(relative) {
  const file = path.join(BUILD_DIR, relative);
  if (!existsSync(file)) {
    fail(`Falta el archivo estático ${relative} en build/client.`);
    return null;
  }
  return readFile(file, "utf8");
}

const sitemapXml = await readBuildFile("sitemap.xml");
const robotsTxt = await readBuildFile("robots.txt");
const rssXml = await readBuildFile("rss.xml");

const sitemapUrls = sitemapXml
  ? [...sitemapXml.matchAll(/<loc>([^<]+)<\/loc>/g)].map((match) => decodeHtml(match[1]))
  : [];
const sitemapSet = new Set(sitemapUrls);

if (new Set(sitemapUrls).size !== sitemapUrls.length) {
  fail("sitemap.xml contiene URLs duplicadas.");
}

for (const url of sitemapUrls) {
  if (!url.startsWith(`${SITE_URL}/`) && url !== SITE_URL) {
    fail(`URL de sitemap fuera de ${SITE_URL}: ${url}`);
    continue;
  }

  const pathname = new URL(url).pathname;

  if (pathname.includes("sin-episodios") || pathname.includes("sin-eventos")) {
    fail(`El sitemap incluye una ruta placeholder: ${url}`);
  }

  if (!existsSync(routeToHtmlFile(pathname))) {
    fail(`URL del sitemap sin HTML prerenderizado: ${url}`);
  }
}

if (robotsTxt) {
  if (!robotsTxt.includes(`Sitemap: ${SITE_URL}/sitemap.xml`)) {
    fail("robots.txt no declara el sitemap del dominio final.");
  }
  if (!robotsTxt.includes("Disallow: /styleguide")) {
    warn("robots.txt no bloquea /styleguide.");
  }
}

if (rssXml) {
  if (!rssXml.startsWith("<?xml")) fail("rss.xml no tiene declaración XML.");
  if (!rssXml.includes("<rss")) fail("rss.xml no parece un feed RSS válido.");
  if (rssXml.includes("localhost") || rssXml.includes("vercel.app")) {
    fail("rss.xml contiene URLs de desarrollo/demo.");
  }
}

const requiredAssets = [
  "favicon.svg",
  "favicon.ico",
  "apple-touch-icon.png",
  "icon-192.png",
  "icon-512.png",
  "site.webmanifest",
];

for (const asset of requiredAssets) {
  if (!existsSync(path.join(BUILD_DIR, asset))) {
    fail(`Falta el asset de marca ${asset} en build/client.`);
  }
}

const htmlFiles = await walkHtmlFiles(BUILD_DIR);
const homeHtml = existsSync(path.join(BUILD_DIR, "index.html"))
  ? await readFile(path.join(BUILD_DIR, "index.html"), "utf8")
  : "";
const isMockBuild = /\/mocks\//.test(homeHtml);
const titles = new Map();
const indexableRoutes = new Set();
let jsonLdPages = 0;

if (isMockBuild) {
  warn("Build con datos mock detectado: se omite la validación de enlaces internos.");
}

for (const file of htmlFiles) {
  const route = htmlFileToRoute(file);
  const html = await readFile(file, "utf8");
  const head = parseHead(html);
  const robots = head.meta.get("name:robots") ?? "";
  const noindex = /\bnoindex\b/i.test(robots);
  const canonical = head.links.find((link) => link.rel === "canonical" && link.href)?.href ?? null;
  const h1Count = (html.match(/<h1\b/gi) ?? []).length;

  if (!/<html[^>]*\blang="es-CL"/i.test(html)) {
    fail(`[${route}] falta lang="es-CL".`);
  }

  if (!head.title.trim()) {
    fail(`[${route}] falta <title>.`);
  } else {
    const previous = titles.get(head.title);
    if (previous && previous !== route) {
      fail(`[${route}] title duplicado con ${previous}: "${head.title}"`);
    }
    titles.set(head.title, route);
  }

  const description = head.meta.get("name:description") ?? "";
  if (!description.trim()) {
    fail(`[${route}] falta meta description.`);
  }

  if (h1Count !== 1) {
    fail(`[${route}] tiene ${h1Count} <h1>; se esperaba exactamente 1.`);
  }

  if (!noindex) {
    indexableRoutes.add(route);

    if (!canonical) {
      fail(`[${route}] es indexable pero no tiene canonical.`);
    } else if (!canonical.startsWith(`${SITE_URL}/`) && canonical !== SITE_URL) {
      fail(`[${route}] canonical fuera de ${SITE_URL}: ${canonical}`);
    }

    const expectedSitemapUrl = sitemapUrls.find((url) => {
      try {
        return routeToHtmlFile(new URL(url).pathname) === file;
      } catch {
        return false;
      }
    });

    if (!expectedSitemapUrl) {
      fail(`[${route}] es indexable y prerenderizada pero no está en sitemap.xml.`);
    } else if (canonical && !canonicalMatches(expectedSitemapUrl, canonical)) {
      fail(`[${route}] canonical (${canonical}) no coincide con sitemap (${expectedSitemapUrl}).`);
    }

    if (head.meta.get("property:og:url") && canonical) {
      const ogUrl = head.meta.get("property:og:url");
      if (!canonicalMatches(ogUrl, canonical)) {
        fail(`[${route}] og:url (${ogUrl}) no coincide con canonical (${canonical}).`);
      }
    }
  } else if (sitemapSet.has(`${SITE_URL}${route === "/" ? "/" : route}`)) {
    fail(`[${route}] está en sitemap pero tiene noindex.`);
  }

  const requiredMeta = [
    "property:og:type",
    "property:og:site_name",
    "property:og:locale",
    "property:og:title",
    "property:og:description",
    "property:og:image",
    "property:og:image:width",
    "property:og:image:height",
    "property:og:image:type",
    "property:og:image:alt",
    "name:twitter:card",
    "name:twitter:title",
    "name:twitter:description",
    "name:twitter:image",
    "name:twitter:image:alt",
  ];

  for (const key of requiredMeta) {
    if (!head.meta.get(key)) {
      fail(`[${route}] falta metadato ${key}.`);
    }
  }

  const ogImage = head.meta.get("property:og:image") ?? "";
  if (ogImage && !/^https?:\/\//i.test(ogImage)) {
    fail(`[${route}] og:image no es absoluta: ${ogImage}`);
  }

  const iconLinks = head.links.filter((link) => link.rel === "icon");
  if (!iconLinks.some((link) => link.href === "/favicon.svg")) {
    fail(`[${route}] no declara /favicon.svg.`);
  }
  if (!iconLinks.some((link) => link.href === "/favicon.ico")) {
    fail(`[${route}] no declara /favicon.ico.`);
  }
  if (!head.links.some((link) => link.rel === "apple-touch-icon")) {
    fail(`[${route}] no declara apple-touch-icon.`);
  }
  if (!head.links.some((link) => link.rel === "manifest")) {
    fail(`[${route}] no declara site.webmanifest.`);
  }
  if (!head.links.some((link) => link.rel === "alternate" && link.type === "application/rss+xml")) {
    warn(`[${route}] no declara el enlace alterno al RSS.`);
  }

  const jsonLdBlocks = parseJsonLd(html);
  if (jsonLdBlocks.length > 0) {
    jsonLdPages += 1;
  }

  for (const block of jsonLdBlocks) {
    try {
      const data = JSON.parse(block);
      const types = collectTypes(data);
      if (!data["@context"]) {
        warn(`[${route}] JSON-LD sin @context.`);
      }
      if (types.size === 0) {
        fail(`[${route}] JSON-LD sin @type.`);
      }
    } catch (error) {
      fail(`[${route}] JSON-LD inválido: ${error instanceof Error ? error.message : error}`);
    }
  }

  // Restos de mocks o entornos de desarrollo en el HTML final.
  if (/localhost|127\.0\.0\.1|vercel\.app/i.test(html)) {
    fail(`[${route}] contiene referencias a localhost o vercel.`);
  }
  if (/\/mocks\//i.test(html)) {
    warn(`[${route}] referencia imágenes de /mocks/.`);
  }

  // Enlaces internos: todos deben resolver a HTML prerenderizado, asset o ruta cliente conocida.
  if (isMockBuild) {
    continue;
  }

  const hrefs = new Set();
  for (const match of html.matchAll(/<a\b[^>]*\bhref="([^"]+)"/gi)) {
    hrefs.add(decodeHtml(match[1]));
  }

  for (const href of hrefs) {
    if (
      !href ||
      href.startsWith("#") ||
      href.startsWith("mailto:") ||
      href.startsWith("tel:") ||
      href.startsWith("javascript:") ||
      /^https?:\/\//i.test(href)
    ) {
      continue;
    }

    const target = new URL(href, `${SITE_URL}${route}`);
    const pathname = target.pathname;

    if (/^\/newsletter\/[0-9]+\/?$/.test(pathname)) {
      continue;
    }

    const candidate = routeToHtmlFile(pathname);
    const assetCandidate = path.join(BUILD_DIR, pathname.slice(1));

    if (!existsSync(candidate) && !existsSync(assetCandidate)) {
      fail(`[${route}] enlace interno roto: ${href}`);
    }
  }
}

const errorCount = errors.length;
const warningCount = warnings.length;

if (errors.length > 0) {
  console.error(`\n[seo-audit] ${errorCount} error(es):\n`);
  for (const error of errors) console.error(`  ✗ ${error}`);
}

if (warnings.length > 0) {
  console.warn(`\n[seo-audit] ${warningCount} advertencia(s):\n`);
  for (const warning of warnings) console.warn(`  ! ${warning}`);
}

if (errors.length > 0) {
  console.error(
    `\n[seo-audit] Falló: ${htmlFiles.length} páginas revisadas, ${sitemapUrls.length} URLs en sitemap, ${jsonLdPages} con JSON-LD.`,
  );
  process.exit(1);
}

console.log(
  `[seo-audit] OK: ${htmlFiles.length} páginas, ${sitemapUrls.length} URLs en sitemap, ${jsonLdPages} con JSON-LD, ${warningCount} advertencia(s).`,
);
