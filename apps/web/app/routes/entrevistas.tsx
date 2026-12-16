import type { Route } from "./+types/entrevistas";

import { ArchivePage } from "~/components/archive-page";
import { api } from "~/lib/api";
import { pageMeta } from "~/lib/seo";
import { getPageFromRequest } from "~/lib/request";

async function loadInterviews(page: number) {
  const { data, meta } = await api.posts({ tipo: "entrevista", page, perPage: 12 });

  return { posts: data, pagination: meta?.pagination ?? null, page };
}

export async function loader({ request }: Route.LoaderArgs) {
  return loadInterviews(getPageFromRequest(request));
}

export async function clientLoader({ request }: Route.ClientLoaderArgs) {
  return loadInterviews(getPageFromRequest(request));
}
clientLoader.hydrate = import.meta.env.VITE_LIVE_CONTENT !== "false";

export const meta: Route.MetaFunction = ({ loaderData }) => {
  const page = loaderData?.page ?? 1;
  const title = page > 1 ? `Entrevistas musicales — página ${page}` : "Entrevistas musicales";
  const description =
    "Conversaciones con artistas, productores y protagonistas de la industria musical chilena y latinoamericana.";

  return pageMeta({
    title,
    description,
    path: `/entrevistas${page > 1 ? `?page=${page}` : ""}`,
  });
};

export default function Entrevistas({ loaderData }: Route.ComponentProps) {
  return (
    <ArchivePage
      eyebrow="/ Formato"
      title="Entrevistas"
      description="Conversaciones con artistas, productores y protagonistas de la escena musical."
      posts={loaderData.posts}
      pagination={loaderData.pagination}
      basePath="/entrevistas"
      emptyTitle="Aún no hay entrevistas"
      emptyDescription="Estamos preparando las primeras conversaciones. Mientras tanto, revisa las últimas noticias."
    />
  );
}
