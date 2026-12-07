import { SiWhatsapp } from "@icons-pack/react-simple-icons";

import { ContactChannels } from "~/components/contact/contact-channels";
import { ContactForm } from "~/components/contact/contact-form";
import { JsonLd } from "~/components/json-ld";
import { Breadcrumbs } from "~/components/ui/breadcrumbs";
import { buttonClasses } from "~/components/ui/button";
import { CONTACT } from "~/lib/contact";
import { siteUrl } from "~/lib/api";
import { defaultOgMetadata } from "~/lib/seo";

const description =
  "Solicita una propuesta para tu música, una cobertura de evento o una colaboración con UP10. También puedes escribirnos por correo o WhatsApp.";

export const meta = () => {
  const canonical = `${siteUrl}/contacto`;

  return [
    { title: "Contacto — UP10" },
    { name: "description", content: description },
    { property: "og:type", content: "website" },
    { property: "og:title", content: "Contacto — UP10" },
    { property: "og:description", content: description },
    { property: "og:url", content: canonical },
    ...defaultOgMetadata(),
    { tagName: "link", rel: "canonical", href: canonical },
  ];
};

const benefits = [
  { value: "136.000", label: "seguidores en Instagram" },
  { value: "+10M", label: "visualizaciones al mes" },
  { value: "2018", label: "año en que comenzamos" },
];

export default function ContactoRoute() {
  const jsonLd = {
    "@context": "https://schema.org",
    "@type": "ContactPage",
    name: "Contacto",
    url: `${siteUrl}/contacto`,
    description,
  };

  return (
    <>
      <JsonLd data={jsonLd} />

      <article>
        <header className="container-up10 py-10 lg:py-16">
          <div className="mx-auto max-w-4xl">
            <Breadcrumbs items={[{ label: "Inicio", href: "/" }, { label: "Contacto" }]} />

            <div className="mt-6">
              <p className="font-heading text-wine text-sm uppercase tracking-[0.12em]">/ Contacto</p>

              <h1 className="font-heading text-wine mt-3 text-[clamp(2.6rem,6vw,5rem)] font-normal uppercase leading-[0.95]">
                Hablemos de tu próximo proyecto
              </h1>

              <p className="font-dek text-ink/70 mt-4 max-w-2xl text-lg leading-relaxed">
                Para artistas, sellos, marcas, productoras y prensa. Cuéntanos qué necesitas y te
                respondemos con los siguientes pasos.
              </p>

              <div className="mt-7 flex flex-wrap gap-3">
                <a href="#propuesta" className={buttonClasses({ size: "lg" })}>
                  Solicitar una propuesta →
                </a>
                <a href="#canales" className={buttonClasses({ variant: "secondary", size: "lg" })}>
                  Otros contactos
                </a>
              </div>
            </div>
          </div>
        </header>

        <section id="canales" aria-labelledby="canales-title" className="container-up10 pb-8 lg:pb-12">
          <div className="mx-auto max-w-4xl">
            <h2
              id="canales-title"
              className="font-dek text-ink/50 mb-3 text-xs font-semibold uppercase tracking-[0.14em]"
            >
              Canales directos
            </h2>

            <ContactChannels />
          </div>
        </section>

        <section
          id="propuesta"
          aria-labelledby="propuesta-title"
          className="bg-wine text-cream font-dek py-14 lg:py-20"
        >
          <div className="container-up10">
            <div className="mx-auto grid max-w-6xl gap-10 lg:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)] lg:items-start lg:gap-14">
              <div className="lg:sticky lg:top-28">
                <p className="font-heading text-cream/70 text-sm uppercase tracking-[0.12em]">
                  / Solicitud de servicios
                </p>

                <h2
                  id="propuesta-title"
                  className="font-heading mt-3 text-[clamp(2.25rem,4.5vw,3.75rem)] uppercase leading-[0.95]"
                >
                  Cuéntanos de tu proyecto
                </h2>

                <p className="text-cream/75 mt-4 max-w-md text-[15px] leading-relaxed">
                  Completa el brief y te responderemos por WhatsApp con los siguientes pasos. Si
                  prefieres, también puedes enviarlo por correo.
                </p>

                <dl className="border-cream/15 mt-8 grid gap-4 border-t pt-6 sm:grid-cols-3 lg:grid-cols-1">
                  {benefits.map((benefit) => (
                    <div key={benefit.value}>
                      <dt className="font-heading text-3xl leading-none">{benefit.value}</dt>
                      <dd className="text-cream/60 mt-1 text-[13px] leading-snug">
                        {benefit.label}
                      </dd>
                    </div>
                  ))}
                </dl>

                <p className="text-cream/60 mt-8 text-[13px] leading-snug">
                  La publicación se agenda de 2 a 10 días hábiles desde la aprobación del diseño.
                </p>

                <a
                  href={CONTACT.whatsappHref}
                  target="_blank"
                  rel="noreferrer noopener"
                  className="text-cream/80 hover:text-cream mt-4 inline-flex items-center gap-2 text-sm underline underline-offset-4 transition-colors"
                >
                  <SiWhatsapp size={15} aria-hidden="true" />
                  ¿Prefieres hablar? Escríbenos por WhatsApp
                </a>
              </div>

              <ContactForm />
            </div>
          </div>
        </section>
      </article>
    </>
  );
}
