import { ApiClientError, type ApiClient, type PostListQuery } from "@up10/api-client";

import {
  mockCategories,
  mockHome,
  mockPages,
  mockPlans,
  mockPlansMeta,
  mockPodcastEpisodes,
  mockPodcastSummaries,
  mockPosts,
} from "../mocks";

/**
 * Implementación de la API sobre fixtures locales.
 * Se usa cuando VITE_USE_MOCKS no es "false".
 */
export function createMockApi(): ApiClient {
  return {
    home: async () => ({ data: mockHome }),

    instagram: async () => ({
      data: mockHome.instagram,
      meta: { mode: "curated" },
    }),

    posts: async (query: PostListQuery = {}) => {
      const perPage = query.perPage ?? 12;
      const page = query.page ?? 1;

      const filtered = mockPosts.filter((post) => {
        if (query.category && post.category.slug !== query.category) return false;
        if (query.tipo && post.tipo !== query.tipo) return false;
        if (query.signal && !post.signals.some((signal) => signal.slug === query.signal)) {
          return false;
        }
        if (query.exclude?.includes(post.id)) return false;
        return true;
      });

      const start = (page - 1) * perPage;
      const data = filtered.slice(start, start + perPage);

      return {
        data,
        meta: {
          pagination: {
            page,
            perPage,
            total: filtered.length,
            totalPages: Math.max(1, Math.ceil(filtered.length / perPage)),
          },
        },
      };
    },

    post: async (slug: string) => {
      const post = mockPosts.find((item) => item.slug === slug);
      if (!post)
        throw new ApiClientError({
          code: "not_found",
          message: "Artículo no encontrado",
          status: 404,
        });
      return { data: post };
    },

    categories: async () => ({ data: mockCategories }),

    events: async () => ({ data: mockHome.events }),

    event: async (slug: string) => {
      const event = mockHome.events.find((item) => item.slug === slug);
      if (!event)
        throw new ApiClientError({
          code: "not_found",
          message: "Evento no encontrado",
          status: 404,
        });
      return { data: { ...event, lineup: [], descriptionHtml: "", seo: mockPages.podcast.seo } };
    },

    podcast: async (query = {}) => {
      const perPage = query.perPage ?? 24;
      const page = query.page ?? 1;
      const start = (page - 1) * perPage;
      const data = mockPodcastSummaries.slice(start, start + perPage);

      return {
        data,
        meta: {
          pagination: {
            page,
            perPage,
            total: mockPodcastSummaries.length,
            totalPages: Math.max(1, Math.ceil(mockPodcastSummaries.length / perPage)),
          },
        },
      };
    },

    podcastEpisode: async (slug: string) => {
      const episode = mockPodcastEpisodes.find((item) => item.slug === slug);
      if (!episode)
        throw new ApiClientError({
          code: "not_found",
          message: "Episodio no encontrado",
          status: 404,
        });
      return { data: episode };
    },

    top10: async () => ({
      data: mockHome.top10,
      meta: {
        playlistUrl: "https://open.spotify.com/playlist/3Iq8oHfADX6oHPi8jYs4vH?si=d633951c19604715",
        syncedAt: "2026-11-27T12:00:00Z",
        chartWeek: "2026-11-27",
      },
    }),

    partners: async () => ({ data: mockHome.partners }),

    plans: async () => ({ data: mockPlans, meta: mockPlansMeta }),

    stats: async () => ({ data: mockHome.stats }),

    page: async (slug: string) => {
      const page = Object.values(mockPages).find((item) => item.slug === slug);
      if (!page)
        throw new ApiClientError({
          code: "not_found",
          message: "Página no encontrada",
          status: 404,
        });
      return { data: page };
    },

    newsletterSubscribe: async () => ({ data: { status: "pending" } }),

    newsletterIssue: async (number: number) => {
      if (number !== 1) {
        throw new ApiClientError({
          code: "not_found",
          message: "Edición no encontrada",
          status: 404,
        });
      }

      const html = `<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Newsletter #1 — UP10</title></head><body style="margin:0;background:#fae3b9;font-family:Georgia,serif;"><main style="max-width:600px;margin:0 auto;padding:48px 24px;text-align:center;"><p style="font-family:Arial Narrow,Arial,sans-serif;font-size:12px;letter-spacing:.16em;text-transform:uppercase;color:#57000b;">UP10</p><h1 style="font-family:'Arial Black',Arial,sans-serif;color:#57000b;font-size:30px;">Las 10 de UP10</h1><p style="color:#3a3a3a;">Vista previa de ejemplo en modo mocks.</p></main></body></html>`;

      return {
        data: {
          number: 1,
          status: "sent",
          subject: "Las 10 de UP10",
          preheader: "",
          period: { start: 0, end: 0 },
          sentAt: 0,
          recipients: 0,
          items: [],
          html,
        },
      };
    },

    search: async (query) => {
      const term = query.q.toLowerCase().trim();
      const perPage = query.perPage ?? 10;
      const matches = mockPosts.filter(
        (post) =>
          post.title.toLowerCase().includes(term) ||
          post.dek?.toLowerCase().includes(term) ||
          post.category.name.toLowerCase().includes(term) ||
          post.signals.some((signal) => signal.name.toLowerCase().includes(term)),
      );

      return {
        data: matches.slice(0, perPage),
        meta: {
          pagination: {
            page: 1,
            perPage,
            total: matches.length,
            totalPages: Math.max(1, Math.ceil(matches.length / perPage)),
          },
          query: query.q,
        },
      };
    },
  };
}
