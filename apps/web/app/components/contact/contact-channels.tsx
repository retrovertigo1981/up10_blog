import { SiWhatsapp } from "@icons-pack/react-simple-icons";
import { Mail, Share2 } from "lucide-react";

import { SocialLinks } from "~/components/social-links";
import { cn } from "~/lib/cn";
import { CONTACT } from "~/lib/contact";

const cardClass =
  "border-wine/15 bg-paper rounded-card flex h-full flex-col gap-3 border p-5 transition-colors";

const eyebrowClass =
  "font-dek text-wine flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.14em]";

/**
 * Canales directos para prensa y consultas generales. El brief de servicios
 * vive en el formulario; estos accesos evitan que todo pase por el formulario.
 */
export function ContactChannels() {
  return (
    <div className="grid gap-3 sm:grid-cols-3">
      <a href={CONTACT.emailHref} className={cn(cardClass, "hover:border-wine/40")}>
        <span className={eyebrowClass}>
          <Mail size={15} aria-hidden="true" />
          Correo
        </span>
        <span className="font-heading text-wine text-xl uppercase leading-none break-all">
          {CONTACT.email}
        </span>
        <span className="font-dek text-ink/60 text-[13px] leading-snug">
          Prensa, consultas y colaboraciones.
        </span>
      </a>

      <a
        href={CONTACT.whatsappHref}
        target="_blank"
        rel="noreferrer noopener"
        className={cn(cardClass, "hover:border-wine/40")}
      >
        <span className={eyebrowClass}>
          <span
            className="bg-wine text-cream flex size-6 items-center justify-center rounded-full"
            aria-hidden="true"
          >
            <SiWhatsapp size={13} />
          </span>
          WhatsApp
        </span>
        <span className="font-heading text-wine text-xl uppercase leading-none">
          {CONTACT.whatsappDisplay}
        </span>
        <span className="font-dek text-ink/60 text-[13px] leading-snug">
          Respuesta directa, de lunes a viernes.
        </span>
      </a>

      <div className={cardClass}>
        <span className={eyebrowClass}>
          <Share2 size={15} aria-hidden="true" />
          Redes
        </span>
        <SocialLinks className="-ml-2" label="Redes sociales de UP10" />
        <span className="font-dek text-ink/60 text-[13px] leading-snug">
          Instagram, TikTok, Facebook y YouTube.
        </span>
      </div>
    </div>
  );
}
