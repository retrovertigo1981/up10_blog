import type { Partner } from "@up10/api-client";

import { PartnerLogo } from "~/components/partner-logo";
import { cn } from "~/lib/cn";
import { resolvePartners } from "~/lib/partner-logos";

export function PartnerGrid({ partners, className }: { partners: Partner[]; className?: string }) {
  const list = resolvePartners(partners);

  return (
    <ul
      className={cn("grid grid-cols-2 gap-x-6 gap-y-8 sm:grid-cols-3 lg:grid-cols-4", className)}
    >
      {list.map((partner) => (
        <li key={partner.id} className="flex min-h-16 items-center justify-center px-2">
          <PartnerLogo
            partner={partner}
            imgClassName="max-h-12 w-auto max-w-full opacity-90 transition-opacity duration-300 hover:opacity-100 sm:max-h-14"
            nameClassName="font-dek text-cream text-center text-sm font-medium uppercase tracking-[0.08em]"
          />
        </li>
      ))}
    </ul>
  );
}
