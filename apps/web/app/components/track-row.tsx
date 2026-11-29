import type { Track } from "@up10/api-client";
import { SiSpotify } from "@icons-pack/react-simple-icons";
import { ArrowDown, ArrowUp, Minus } from "lucide-react";

import { cn } from "~/lib/cn";

import { Image } from "./ui/image";

function pad(value: number) {
  return String(value).padStart(2, "0");
}

function Movement({ track }: { track: Track }) {
  const badge =
    "rounded-button px-2 py-0.5 text-[0.625rem] font-semibold uppercase tracking-[0.08em] 2xl:text-[0.6875rem]";

  if (track.movement === "new") {
    return <span className={cn(badge, "bg-cream text-wine")}>Nuevo</span>;
  }

  if (track.movement === "reentry" || track.isReentry) {
    return <span className={cn(badge, "border-cream/40 text-cream border")}>Reingreso</span>;
  }

  if (track.movement === "same" || track.previousPosition == null) {
    return (
      <span
        className="text-cream/60 flex items-center"
        aria-label="Se mantiene en la misma posición"
      >
        <Minus className="size-4" aria-hidden="true" />
      </span>
    );
  }

  const diff = Math.abs(track.previousPosition - track.position);
  const isUp = track.movement === "up";

  return (
    <span className="text-cream/80 flex items-center gap-1 text-sm tabular-nums 2xl:text-base">
      <span className="sr-only">
        {isUp ? `Subió ${diff}` : `Bajó ${diff}`} {diff === 1 ? "posición" : "posiciones"}
      </span>
      {isUp ? (
        <ArrowUp className="size-4" aria-hidden="true" />
      ) : (
        <ArrowDown className="size-4" aria-hidden="true" />
      )}
      <span aria-hidden="true">{diff}</span>
    </span>
  );
}

/**
 * Stats en una línea bajo el artista en móvil/tablet y en columnas propias
 * desde 2xl (1536 px), donde la tabla tiene espacio real.
 */
function Stats({ track }: { track: Track }) {
  const previous = track.previousPosition;
  const weeks = track.weeksOnChart && track.weeksOnChart > 0 ? track.weeksOnChart : null;
  const peak = track.peakPosition && track.peakPosition > 0 ? track.peakPosition : null;
  const no1 = track.weeksAtNo1 && track.weeksAtNo1 > 0 ? track.weeksAtNo1 : null;

  return (
    <dl className="track-chart-stats text-cream/70 text-xs leading-tight 2xl:text-sm">
      <div className={cn("track-stat-prev", previous == null && "hidden 2xl:block")}>
        <dt className="sr-only">Posición anterior</dt>
        <dd>
          {previous == null ? (
            "—"
          ) : (
            <>
              <span className="2xl:hidden">Ant. </span>
              {pad(previous)}
            </>
          )}
        </dd>
      </div>

      <div className={cn("track-stat-sem", weeks == null && "hidden 2xl:block")}>
        <dt className="sr-only">Semanas en el ranking</dt>
        <dd>
          {weeks == null ? (
            "—"
          ) : (
            <>
              {weeks}
              <span className="2xl:hidden"> sem</span>
            </>
          )}
        </dd>
      </div>

      <div className={cn("track-stat-peak", peak == null && "hidden 2xl:block")}>
        <dt className="sr-only">Mejor posición</dt>
        <dd>
          {peak == null ? (
            "—"
          ) : (
            <>
              <span className="2xl:hidden">Mejor </span>
              {pad(peak)}
            </>
          )}
        </dd>
      </div>

      <div className={cn("track-stat-no1", no1 == null && "hidden 2xl:block")}>
        <dt className="sr-only">Semanas en el número 1</dt>
        <dd>
          {no1 == null ? (
            "—"
          ) : (
            <>
              {no1}
              <span className="2xl:hidden"> en N°1</span>
            </>
          )}
        </dd>
      </div>
    </dl>
  );
}

/** Cabecera visual de columnas; solo se muestra desde 2xl. */
export function TrackChartHeader() {
  return (
    <div
      aria-hidden="true"
      className="track-chart-head text-cream/55 border-cream/15 hidden border-b px-6 py-4 text-[11px] uppercase tracking-[0.12em] 2xl:grid"
    >
      <span>#</span>
      <span />
      <span>Canción</span>
      <span className="text-center">Ant.</span>
      <span className="text-center">Mov.</span>
      <span className="text-center">Sem.</span>
      <span className="text-center">Peak</span>
      <span className="text-center">N°1</span>
      <span />
    </div>
  );
}

export function TrackRow({ track }: { track: Track }) {
  const isTop = track.position <= 3;

  return (
    <li className="track-chart-row text-cream hover:bg-cream/[0.05] group transition-colors">
      <span
        className={cn(
          "track-chart-rank font-heading text-[2rem] tabular-nums leading-none 2xl:text-[2.75rem]",
          isTop ? "text-cream" : "text-cream/55",
        )}
      >
        {pad(track.position)}
      </span>

      <Image
        data={track.cover}
        ratio="1:1"
        className="track-chart-cover w-full"
        imgClassName="transition-transform duration-300 group-hover:scale-[1.03]"
      />

      <div className="track-chart-song min-w-0">
        <p className="font-heading line-clamp-2 text-[clamp(1.125rem,1.35vw,1.5rem)] leading-[1.1] 2xl:line-clamp-1">
          {track.title}
        </p>
        <p className="text-cream/65 mt-1 text-sm leading-snug 2xl:text-base">{track.artist}</p>
      </div>

      <Stats track={track} />

      <div className="track-chart-actions">
        <div className="track-chart-move">
          <Movement track={track} />
        </div>

        <a
          href={track.spotifyUrl}
          target="_blank"
          rel="noreferrer noopener"
          aria-label={`Escuchar ${track.title} de ${track.artist} en Spotify`}
          className="track-chart-spotify text-cream/60 hover:text-cream focus-visible:outline-cream shrink-0 p-2.5 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 2xl:p-3"
        >
          <SiSpotify size={19} aria-hidden="true" />
        </a>
      </div>
    </li>
  );
}
