import { Link } from "react-router";

import { CONTACT } from "~/lib/contact";

import { AgencySignature } from "./agency-signature";
import { SocialLinks } from "./social-links";

const sections = [
  { label: "Noticias", href: "/noticias" },
  { label: "Entrevistas", href: "/entrevistas" },
  { label: "Eventos", href: "/eventos" },
  { label: "Ranking", href: "/top10" },
];

const institutional = [
  { label: "Nosotros", href: "/nosotros" },
  { label: "Podcast", href: "/podcast" },
  { label: "Contacto", href: "/contacto" },
];

export function SiteFooter() {
  return (
    <footer className="border-wine bg-cream mt-24 border-t">
      <div className="container-up10 grid gap-12 py-14 md:grid-cols-4">
        <div className="md:col-span-2">
          <img
            src="/brand/logo-mark.svg"
            alt=""
            width={32}
            height={34}
            className="mb-4 h-9 w-auto"
          />
          <p className="font-heading text-wine text-4xl">MÁS MÚSICA, MENOS PROBLEMAS.</p>
          <p className="text-ink/70 mt-4 max-w-sm text-[15px]">
            Revista musical, productora de eventos y plataforma de contenido sobre cultura musical
            chilena y latinoamericana.
          </p>
          <div className="font-ui mt-6 flex flex-wrap items-center gap-x-5 gap-y-2 text-[15px] font-medium">
            <a href={CONTACT.emailHref} className="text-wine underline underline-offset-4">
              {CONTACT.email}
            </a>
            <a
              href={CONTACT.whatsappHref}
              target="_blank"
              rel="noreferrer noopener"
              className="text-wine underline underline-offset-4"
            >
              {CONTACT.whatsappDisplay}
            </a>
          </div>

          <SocialLinks className="-ml-2 mt-4" label="Redes sociales de UP10" />
        </div>

        <nav aria-label="Secciones">
          <h2 className="font-heading text-wine text-lg font-normal tracking-wide">SECCIONES</h2>
          <ul className="mt-4 space-y-2">
            {sections.map((item) => (
              <li key={item.href}>
                <Link
                  to={item.href}
                  className="font-ui text-ink/80 hover:text-wine text-[15px] font-medium"
                >
                  {item.label}
                </Link>
              </li>
            ))}
          </ul>
        </nav>

        <nav aria-label="Institucional">
          <h2 className="font-heading text-wine text-lg font-normal tracking-wide">UP10</h2>
          <ul className="mt-4 space-y-2">
            {institutional.map((item) => (
              <li key={item.href}>
                <Link
                  to={item.href}
                  className="font-ui text-ink/80 hover:text-wine text-[15px] font-medium"
                >
                  {item.label}
                </Link>
              </li>
            ))}
          </ul>
        </nav>
      </div>

      <div className="border-wine-soft container-up10 flex flex-col items-center gap-3 border-t py-6 text-[13px] md:grid md:grid-cols-[1fr_auto_1fr] md:items-center">
        <p className="text-ink/60 text-center md:text-left">
          © {new Date().getFullYear()} UP10. Todos los derechos reservados.
        </p>
        <AgencySignature />
        <div className="flex justify-center gap-5 md:justify-end">
          <Link to="/privacidad" className="font-ui text-ink/60 hover:text-wine font-medium">
            Privacidad
          </Link>
          <Link to="/terminos" className="font-ui text-ink/60 hover:text-wine font-medium">
            Términos
          </Link>
        </div>
      </div>
    </footer>
  );
}
