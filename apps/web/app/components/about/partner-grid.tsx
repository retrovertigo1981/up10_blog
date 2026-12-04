import type { Partner } from "@up10/api-client";

import { PartnerLogo } from "~/components/partner-logo";
import { cn } from "~/lib/cn";
import { resolvePartners } from "~/lib/partner-logos";

export function PartnerGrid({ partners, className }: { partners: Partner[]; className?: string }) {
  const list = resolvePartners(partners);

  return (
    <ul className={cn("grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4", className)}>
      {list.map((partner) => (
        <li
          key={partner.id}
          className="border-wine/15 bg-paper rounded-card flex min-h-24 items-center justify-center border px-4 py-5"
        >
          <PartnerLogo
            partner={partner}
            imgClassName="max-h-12 w-auto max-w-full"
            nameClassName="text-wine text-center text-sm"
          />
        </li>
      ))}
    </ul>
  );
}
