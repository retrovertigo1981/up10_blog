/* El clic en el backdrop complementa el cierre nativo de <dialog> (Esc) y el
   botón de cerrar. La regla de a11y no modela el comportamiento de <dialog>. */
/* eslint-disable jsx-a11y/click-events-have-key-events, jsx-a11y/no-noninteractive-element-interactions */

import type { PodcastEpisodeSummary } from "@up10/api-client";
import { useQuery } from "@tanstack/react-query";
import { useLenis } from "lenis/react";
import { X } from "lucide-react";
import { useEffect, useRef } from "react";

import { api, siteUrl } from "~/lib/api";

import { PodcastEpisodeBody, PodcastEpisodeHeader } from "./podcast-episode-details";
import { ShareButtons } from "./share-buttons";
import { ButtonLink } from "./ui/button";
import { YouTubeLite } from "./youtube-lite";

export function PodcastEpisodeModal({
  episode,
  onClose,
}: {
  episode: PodcastEpisodeSummary;
  onClose: () => void;
}) {
  const dialogRef = useRef<HTMLDialogElement>(null);
  const closingRef = useRef(false);
  const lenis = useLenis();

  const {
    data: detail,
    isPending,
    isError,
  } = useQuery({
    queryKey: ["podcast-episode", episode.slug],
    queryFn: async () => (await api.podcastEpisode(episode.slug)).data,
    retry: false,
    staleTime: 60_000,
  });

  useEffect(() => {
    const dialog = dialogRef.current;
    if (!dialog) return;

    lenis?.stop();

    if (!dialog.open) {
      if (typeof dialog.showModal === "function") {
        dialog.showModal();
      } else {
        dialog.setAttribute("open", "");
      }
    }

    return () => {
      closingRef.current = true;

      if (dialog.open) {
        if (typeof dialog.close === "function") {
          dialog.close();
        } else {
          dialog.removeAttribute("open");
        }
      }

      lenis?.start();
    };
  }, [lenis]);

  function requestClose() {
    const dialog = dialogRef.current;
    if (!dialog) return;

    if (typeof dialog.close === "function") {
      dialog.close();
    } else {
      dialog.removeAttribute("open");
      handleClose();
    }
  }

  function handleClose() {
    if (closingRef.current) return;
    onClose();
  }

  const current = detail ?? episode;

  return (
    <dialog
      ref={dialogRef}
      aria-label={`Episodio: ${episode.title}`}
      className="podcast-dialog bg-paper text-ink"
      data-lenis-prevent
      onClose={handleClose}
      onClick={(event) => {
        if (event.target === event.currentTarget) requestClose();
      }}
    >
      <header className="border-wine/15 bg-paper sticky top-0 z-10 flex items-center justify-between gap-4 border-b px-4 py-3 lg:px-6">
        <p className="font-heading text-wine text-xs uppercase tracking-[0.12em]">UP10 Podcast</p>

        <button
          type="button"
          onClick={requestClose}
          aria-label="Cerrar episodio"
          className="text-wine hover:bg-wine/10 rounded-button flex size-10 items-center justify-center"
        >
          <X className="size-5" aria-hidden="true" />
        </button>
      </header>

      <div className="px-4 pt-4 lg:px-6 lg:pt-6">
        <YouTubeLite id={episode.video.id} title={episode.title} poster={episode.thumbnail} />
      </div>

      <div className="px-5 py-6 lg:px-8 lg:py-8">
        <PodcastEpisodeHeader
          episode={current}
          titleAs="h2"
          titleClassName="text-[clamp(1.75rem,3.5vw,2.75rem)]"
        />

        {isPending ? (
          <p role="status" className="text-ink/50 mt-6 text-sm">
            Cargando detalle del episodio…
          </p>
        ) : isError || !detail ? (
          <p
            role="alert"
            className="bg-wine/5 border-wine/20 rounded-card text-ink/75 mt-6 border p-4 text-sm"
          >
            No pudimos cargar el detalle completo. Puedes verlo en la página del episodio.
          </p>
        ) : (
          <PodcastEpisodeBody
            html={detail.descriptionHtml}
            guests={current.guests}
            guestHeadingLevel="h3"
            className="mt-8"
          />
        )}

        <div className="border-wine/15 mt-8 flex flex-wrap items-center justify-between gap-3 border-t pt-6">
          <ButtonLink to={`/podcast/${episode.slug}`} variant="primary" size="sm">
            Ver página del episodio →
          </ButtonLink>

          <ShareButtons url={`${siteUrl}/podcast/${episode.slug}`} title={episode.title} />
        </div>
      </div>
    </dialog>
  );
}
