import type { Route } from "./+types/top10";

import { useQuery } from "@tanstack/react-query";

import { JsonLd } from "~/components/json-ld";
import { TrackRow } from "~/components/track-row";
import { ButtonLink } from "~/components/ui/button";
import { ComingSoon } from "~/components/ui/coming-soon";
import { api, siteUrl } from "~/lib/api";
import { defaultOgMetadata } from "~/lib/seo";

const syncedFormatter = new Intl.DateTimeFormat("es-CL", {
  dateStyle: "long",
  timeStyle: "short",
});

const weekFormatter = new Intl.DateTimeFormat("es-CL", {
  dateStyle: "long",
  timeZone: "America/Santiago",
});

function formatChartWeek(value?: string) {
  if (!value) {
    return null;
  }

  const date = new Date(`${value}T12:00:00`);

  return Number.isNaN(date.getTime()) ? null : weekFormatter.format(date);
}

async function loadTop10() {
  const { data, meta } = await api.top10();

  return {
    tracks: data,
    playlistUrl: meta?.playlistUrl,
    syncedAt: meta?.syncedAt,
    chartWeek: meta?.chartWeek,
  };
}

export async function loader() {
  return loadTop10();
}

export async function clientLoader() {
  return loadTop10();
}
clientLoader.hydrate = import.meta.env.VITE_LIVE_CONTENT !== "false";

export const meta: Route.MetaFunction = () => [
  { title: "Ranking UP10 — Las 10 canciones del momento" },
  {
    name: "description",
    content:
      "El Ranking UP10 con las 10 canciones del momento, ordenadas desde la playlist oficial de Spotify. Posiciones, movimientos, semanas y peak.",
  },
  ...defaultOgMetadata(),
  { tagName: "link", rel: "canonical", href: `${siteUrl}/top10` },
];

export default function Top10({ loaderData }: Route.ComponentProps) {
  const { tracks, playlistUrl, syncedAt, chartWeek } = loaderData;

  const initial = {
    data: tracks,
    meta: { playlistUrl, syncedAt, chartWeek },
  };

  const { data: payload = initial } = useQuery({
    queryKey: ["top10"],
    queryFn: () => api.top10(),
    initialData: initial,
    refetchOnMount: "always",
    refetchInterval: 5 * 60 * 1000,
    refetchOnWindowFocus: true,
  });

  const currentTracks = payload.data ?? [];
  const currentPlaylistUrl = payload.meta?.playlistUrl ?? playlistUrl;
  const currentSyncedAt = payload.meta?.syncedAt ?? syncedAt;
  const currentChartWeek = formatChartWeek(payload.meta?.chartWeek ?? chartWeek);

  const jsonLd = {
    "@context": "https://schema.org",
    "@type": "ItemList",
    name: "Ranking UP10",
    url: `${siteUrl}/top10`,
    itemListElement: currentTracks.map((track, index) => ({
      "@type": "ListItem",
      position: index + 1,
      name: track.title,
      url: track.spotifyUrl || `${siteUrl}/top10`,
    })),
  };

  return (
    <>
      <JsonLd data={jsonLd} />

      <section className="container-up10 py-14 lg:py-20">
        <div className="grid w-full min-w-0 gap-10 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:gap-16">
          <div className="min-w-0 lg:sticky lg:top-28 lg:self-start">
            <p className="font-heading text-wine text-sm uppercase tracking-[0.12em]">/ Ranking</p>

            <h1 className="font-heading text-wine mt-3 text-[clamp(3rem,7vw,6rem)] uppercase leading-none">
              RANKING UP10
            </h1>

            <p className="text-ink/70 mt-5 max-w-xl text-lg leading-relaxed">
              Las 10 canciones del momento, ordenadas desde la playlist oficial de UP10. Cada semana
              se actualiza con los movimientos, las nuevas entradas y el historial.
            </p>

            {currentChartWeek ? (
              <p className="text-ink/50 mt-3 text-sm">Semana del {currentChartWeek}</p>
            ) : null}

            {currentPlaylistUrl ? (
              <ButtonLink to={currentPlaylistUrl} variant="primary" className="mt-8">
                Abrir playlist en Spotify →
              </ButtonLink>
            ) : null}
          </div>

          <div className="min-w-0">
            {currentTracks.length > 0 ? (
              <>
                <ol className="min-w-0 space-y-3">
                  {currentTracks.map((track) => (
                    <TrackRow key={`${track.position}-${track.title}`} track={track} />
                  ))}
                </ol>

                <p className="text-ink/50 mt-6 text-xs">
                  Datos de Spotify.
                  {currentSyncedAt
                    ? ` Actualizado el ${syncedFormatter.format(new Date(currentSyncedAt))}.`
                    : null}
                </p>
              </>
            ) : (
              <ComingSoon
                variant="card"
                title="El ranking vuelve pronto"
                description="Estamos actualizando la playlist oficial. Mientras tanto, puedes escucharla en Spotify."
                cta={
                  currentPlaylistUrl
                    ? { label: "Abrir en Spotify", href: currentPlaylistUrl }
                    : undefined
                }
              />
            )}
          </div>
        </div>
      </section>
    </>
  );
}
