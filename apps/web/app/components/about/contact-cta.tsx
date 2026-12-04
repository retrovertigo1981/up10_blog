import { CONTACT } from "~/lib/contact";

export function ContactCta() {
  return (
    <section
      aria-labelledby="conversemos-title"
      className="bg-wine text-cream mt-16 py-16 lg:py-20"
    >
      <div className="container-up10 grid gap-8 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-end">
        <div>
          <p className="font-heading text-cream/60 text-sm uppercase tracking-[0.12em]">
            / Conversemos
          </p>
          <h2
            id="conversemos-title"
            className="font-section mt-3 max-w-[18ch] text-[clamp(2.25rem,5vw,4rem)] font-black uppercase leading-[0.95] tracking-[-0.01em]"
          >
            Hablemos de tu próximo proyecto
          </h2>
          <p className="font-dek text-cream/75 mt-4 max-w-xl text-lg leading-relaxed">
            Escríbenos y te respondemos a la brevedad.
          </p>
        </div>

        <div className="flex flex-col gap-3 sm:flex-row lg:flex-col lg:items-end">
          <a
            href={CONTACT.emailHref}
            className="bg-cream text-wine rounded-button font-display inline-flex min-h-12 items-center justify-center px-6 text-[12px] font-semibold uppercase tracking-[0.08em] transition-opacity hover:opacity-90"
          >
            {CONTACT.email}
          </a>
          <a
            href={CONTACT.whatsappHref}
            target="_blank"
            rel="noreferrer noopener"
            className="border-cream/40 text-cream rounded-button font-display hover:bg-cream/10 inline-flex min-h-12 items-center justify-center border px-6 text-[12px] font-semibold uppercase tracking-[0.08em] transition-colors"
          >
            {CONTACT.whatsappDisplay}
          </a>
        </div>
      </div>
    </section>
  );
}
