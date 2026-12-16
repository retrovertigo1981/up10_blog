import type { Route } from "./+types/noticia";

import { ApiClientError } from "@up10/api-client";

import { ArticlePage } from "~/components/article-page";
import { api } from "~/lib/api";
import { pageMeta } from "~/lib/seo";

async function loadPost(slug: string) {
  try {
    const { data } = await api.post(slug);
    return { post: data };
  } catch (error) {
    if (error instanceof ApiClientError && error.status === 404) {
      throw new Response("Noticia no encontrada", { status: 404 });
    }

    throw error;
  }
}

export async function loader({ params }: Route.LoaderArgs) {
  return loadPost(params.slug);
}

export async function clientLoader({ params }: Route.ClientLoaderArgs) {
  return loadPost(params.slug);
}
clientLoader.hydrate = import.meta.env.VITE_LIVE_CONTENT !== "false";

export const meta: Route.MetaFunction = ({ loaderData }) => {
  const post = loaderData?.post;

  if (!post) {
    return pageMeta({
      title: "Noticia no encontrada",
      description: "La noticia que buscas no existe o no está disponible.",
      noindex: true,
    });
  }

  return pageMeta({
    title: post.seo.title,
    description: post.seo.description,
    path: `/noticias/${post.slug}`,
    canonical: post.seo.canonical || undefined,
    image: post.seo.ogImage ?? post.cover,
    type: "article",
    noindex: post.seo.noindex,
    publishedTime: post.publishedAt,
    modifiedTime: post.updatedAt,
    section: post.category.name,
    author: post.author.name,
  });
};

export default function Noticia({ loaderData }: Route.ComponentProps) {
  return <ArticlePage post={loaderData.post} />;
}
