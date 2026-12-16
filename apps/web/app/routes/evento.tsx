import type { Route } from "./+types/evento";

import { ApiClientError } from "@up10/api-client";

import { EventPage } from "~/components/event-page";
import { ButtonLink } from "~/components/ui/button";
import { api } from "~/lib/api";
import { pageMeta } from "~/lib/seo";

/** Ruta de relleno para que el build prerenderice aunque no haya eventos aún. */
const EMPTY_SLUG = "sin-eventos";

async function loadEvent(slug: string) {
  try {
    const { data } = await api.event(slug);
    return { event: data };
  } catch (error) {
    if (error instanceof ApiClientError && error.status === 404) {
      if (slug === EMPTY_SLUG) {
        return { event: null };
      }

      throw new Response("Evento no encontrado", { status: 404 });
    }

    throw error;
  }
}

export async function loader({ params }: Route.LoaderArgs) {
  return loadEvent(params.slug);
}

export async function clientLoader({ params }: Route.ClientLoaderArgs) {
  return loadEvent(params.slug);
}
clientLoader.hydrate = import.meta.env.VITE_LIVE_CONTENT !== "false";

export const meta: Route.MetaFunction = ({ loaderData }) => {
  const event = loaderData?.event;

  if (!event) {
    return pageMeta({
      title: "Evento no encontrado",
      description: "El evento que buscas no existe o no está disponible.",
      noindex: true,
    });
  }

  return pageMeta({
    title: event.seo.title,
    description: event.seo.description,
    path: `/eventos/${event.slug}`,
    image: event.image,
    type: "article",
    noindex: event.seo.noindex,
  });
};

export default function Evento({ loaderData }: Route.ComponentProps) {
  const { event } = loaderData;

  if (!event) {
    return (
      <section className="container-up10 flex min-h-[60vh] flex-col justify-center py-16 lg:py-24">
        <p className="font-heading text-wine text-sm uppercase tracking-[0.12em]">/ Eventos</p>
        <h1 className="font-heading text-wine mt-3 text-[clamp(2.5rem,5vw,4rem)] font-normal uppercase leading-none">
          Evento no encontrado
        </h1>
        <p className="text-ink/70 mt-4 max-w-lg text-lg leading-relaxed">
          Todavía no hay eventos publicados o el enlace cambió.
        </p>
        <ButtonLink to="/eventos" className="mt-8 w-fit">
          Ver agenda →
        </ButtonLink>
      </section>
    );
  }

  return <EventPage event={event} />;
}
