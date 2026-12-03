import type { Route } from "./+types/top10";

import { useQuery } from "@tanstack/react-query";

import { JsonLd } from "~/components/json-ld";
import { TrackChartHeader, TrackRow } from "~/components/track-row";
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
        <div className="grid w-full min-w-0 gap-10 lg:grid-cols-[minmax(0,4fr)_minmax(0,8fr)] lg:gap-14 xl:gap-16">
          <div className="min-w-0 lg:sticky lg:top-28 lg:self-start">
            <p className="font-heading text-wine text-sm uppercase tracking-[0.12em]">/ Ranking</p>

            <h1 className="font-section text-wine mt-3 text-[clamp(2.5rem,5vw,4.5rem)] font-black uppercase leading-none tracking-[-0.01em]">
              RANKING UP10
            </h1>

            <p className="text-ink/70 mt-5 max-w-xl text-lg leading-relaxed">
              Las 10 canciones del momento, ordenadas desde la playlist oficial de UP10. Cada semana
              se actualiza con los movimientos, las nuevas entradas y el historial.
            </p>

            {currentPlaylistUrl ? (
              <ButtonLink to={currentPlaylistUrl} variant="primary" className="mt-8">
                Abrir playlist en Spotify →
              </ButtonLink>
            ) : null}
          </div>

          <div className="min-w-0">
            <div className="mb-4 flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
              <p className="font-heading text-wine text-base uppercase tracking-[0.1em] lg:text-lg">
                {currentChartWeek ? `Semana del ${currentChartWeek}` : "Ranking UP10"}
              </p>

              {currentSyncedAt ? (
                <p className="text-ink/50 text-xs">
                  Actualizado el {syncedFormatter.format(new Date(currentSyncedAt))}
                </p>
              ) : null}
            </div>

            {currentTracks.length > 0 ? (
              <>
                <div className="rounded-card overflow-hidden bg-[linear-gradient(130deg,#000000_0%,#57000B_100%)] shadow-[0_24px_60px_-32px_rgba(87,0,11,0.5)]">
                  <TrackChartHeader />

                  <ol className="divide-cream/10 divide-y">
                    {currentTracks.map((track) => (
                      <TrackRow key={`${track.position}-${track.title}`} track={track} />
                    ))}
                  </ol>
                </div>

                <p className="text-ink/55 mt-4 text-xs">
                  Datos de Spotify. La posición anterior, las semanas y el peak se actualizan
                  semanalmente.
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
