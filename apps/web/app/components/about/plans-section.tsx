import type { Plan } from "@up10/api-client";
import { SiWhatsapp } from "@icons-pack/react-simple-icons";

import { SectionHeading } from "~/components/ui/section-heading";
import { Image } from "~/components/ui/image";
import { cn } from "~/lib/cn";
import { CONTACT } from "~/lib/contact";

export type PlansMeta = {
  plansPublic: boolean;
  showPrices: boolean;
  plansTitle: string;
  plansIntro: string;
  plansCtaLabel: string;
  plansCtaUrl: string;
};

function formatPrice(plan: Plan) {
  if (plan.price === null) return null;

  try {
    return new Intl.NumberFormat("es-CL", {
      style: "currency",
      currency: plan.currency || "CLP",
      maximumFractionDigits: 0,
    }).format(plan.price);
  } catch {
    return `$${plan.price.toLocaleString("es-CL")}`;
  }
}

function PlanImagePlaceholder({ name }: { name: string }) {
  return (
    <div aria-hidden="true" className="bg-wine relative aspect-[4/3] overflow-hidden">
      <div className="absolute inset-0 bg-[radial-gradient(circle_at_25%_20%,rgba(250,227,185,0.22),transparent_60%)]" />
      <span className="font-heading text-cream/85 absolute inset-0 flex items-center justify-center px-6 text-center text-2xl uppercase leading-none">
        {name}
      </span>
    </div>
  );
}

export function PlansSection({ plans, meta }: { plans: Plan[]; meta: PlansMeta }) {
  const showCards = meta.plansPublic && plans.length > 0;

  return (
    <section aria-labelledby="planes-title" className="container-up10 py-14 lg:py-20">
      <SectionHeading id="planes-title" eyebrow="/ Servicios">
        {meta.plansTitle}
      </SectionHeading>

      {meta.plansIntro ? (
        <p className="font-dek text-ink/70 mt-5 max-w-2xl text-lg leading-relaxed">
          {meta.plansIntro}
        </p>
      ) : null}

      {showCards ? (
        <div className="mt-10 grid gap-6 md:grid-cols-3">
          {plans.map((plan) => (
            <article
              key={plan.id}
              className={cn(
                "border-wine/15 bg-paper rounded-card flex flex-col overflow-hidden border",
                plan.featured && "ring-wine/30 ring-2",
              )}
            >
              {plan.image ? (
                <Image data={plan.image} ratio="4:3" sizes="(min-width: 768px) 33vw, 100vw" />
              ) : (
                <PlanImagePlaceholder name={plan.name} />
              )}

              <div className="flex flex-1 flex-col p-6">
                <h3 className="font-heading text-wine text-2xl font-normal uppercase leading-none">
                  {plan.name}
                </h3>

                {meta.showPrices && plan.price !== null ? (
                  <p className="font-heading text-wine mt-3 text-3xl leading-none">
                    {formatPrice(plan)}
                    {plan.priceNote ? (
                      <span className="text-ink/50 ml-2 text-sm">{plan.priceNote}</span>
                    ) : null}
                  </p>
                ) : null}

                {plan.description ? (
                  <p className="font-dek text-ink/70 mt-3 text-[15px] leading-relaxed">
                    {plan.description}
                  </p>
                ) : null}

                {plan.features.length > 0 ? (
                  <ul className="text-ink/70 mt-4 space-y-2 text-sm">
                    {plan.features.map((feature) => (
                      <li key={feature} className="flex gap-2">
                        <span aria-hidden="true" className="text-wine">
                          •
                        </span>
                        <span>{feature}</span>
                      </li>
                    ))}
                  </ul>
                ) : null}
              </div>
            </article>
          ))}
        </div>
      ) : null}

      <div className="bg-wine text-cream rounded-card mt-10 flex flex-col gap-6 p-7 sm:p-9 lg:flex-row lg:items-center lg:justify-between">
        <div className="max-w-xl">
          <p className="font-heading text-2xl uppercase leading-none sm:text-3xl">
            ¿Necesitas una propuesta?
          </p>
          <p className="font-dek text-cream/75 mt-2 text-sm leading-relaxed">
            Escríbenos y armamos un plan a tu medida.
          </p>
        </div>

        <div className="flex flex-wrap gap-3">
          <a
            href={meta.plansCtaUrl}
            className="bg-cream text-wine rounded-button font-display inline-flex min-h-11 items-center px-5 text-[12px] font-semibold uppercase tracking-[0.08em] transition-opacity hover:opacity-90"
          >
            {meta.plansCtaLabel} →
          </a>
          <a
            href={CONTACT.whatsappHref}
            target="_blank"
            rel="noreferrer noopener"
            aria-label={`Escríbenos por WhatsApp al ${CONTACT.whatsappDisplay}`}
            title="WhatsApp"
            className="bg-cream text-wine hover:bg-cream/90 inline-flex size-11 shrink-0 items-center justify-center rounded-full transition-colors"
          >
            <SiWhatsapp size={20} aria-hidden="true" />
          </a>
        </div>
      </div>
    </section>
  );
}
