import type { Partner } from "@up10/api-client";

import { cn } from "~/lib/cn";
import { localPartnerLogo } from "~/lib/partner-logos";

/**
 * Logo de una marca con respaldo local.
 *
 * Se usa tanto en la marquesina del home como en la grilla de Nosotros para que
 * ambos lugares muestren exactamente el mismo logo y el mismo fallback.
 */
export function PartnerLogo({
  partner,
  imgClassName,
  nameClassName,
}: {
  partner: Partner;
  imgClassName?: string;
  nameClassName?: string;
}) {
  const remote = partner.logo;
  const local = remote ? null : localPartnerLogo(partner.name);
  const src = remote?.src ?? local?.src;
  const width = remote?.width ?? local?.width ?? 340;
  const height = remote?.height ?? local?.height ?? 144;

  if (!src) {
    return (
      <span className={cn("font-heading text-xl uppercase tracking-wide", nameClassName)}>
        {partner.name}
      </span>
    );
  }

  return (
    <picture>
      {remote?.webp ? <source type="image/webp" srcSet={remote.webp.src} /> : null}
      <img
        src={src}
        alt={partner.name}
        width={width}
        height={height}
        loading="lazy"
        decoding="async"
        className={cn("object-contain", imgClassName)}
      />
    </picture>
  );
}
