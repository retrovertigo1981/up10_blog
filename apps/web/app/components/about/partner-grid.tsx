import type { Partner } from "@up10/api-client";

import { cn } from "~/lib/cn";

export function PartnerGrid({ partners, className }: { partners: Partner[]; className?: string }) {
  if (partners.length === 0) return null;

  return (
    <ul className={cn("grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4", className)}>
      {partners.map((partner) => (
        <li
          key={partner.id}
          className="border-wine/15 bg-paper rounded-card flex min-h-24 items-center justify-center border px-4 py-5"
        >
          {partner.logo ? (
            <img
              src={partner.logo.src}
              alt={partner.name}
              width={partner.logo.width}
              height={partner.logo.height}
              loading="lazy"
              decoding="async"
              className="max-h-12 w-auto max-w-full object-contain"
            />
          ) : (
            <span className="font-heading text-wine text-center text-sm uppercase tracking-[0.08em]">
              {partner.name}
            </span>
          )}
        </li>
      ))}
    </ul>
  );
}
