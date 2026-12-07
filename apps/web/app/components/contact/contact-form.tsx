import { SiWhatsapp } from "@icons-pack/react-simple-icons";
import { useEffect, useRef, useState } from "react";
import { Link } from "react-router";

import { Button } from "~/components/ui/button";
import { cn } from "~/lib/cn";
import {
  CONTACT_FORM_STEPS,
  EMPTY_CONTACT_REQUEST,
  MAX_HEADLINE_WORDS,
  PUBLICITY_OPTIONS,
  SERVICE_OPTIONS,
  buildContactMailtoUrl,
  buildContactWhatsappUrl,
  countWords,
  dateFieldLabel,
  formatContactDate,
  optionLabel,
  todayInputValue,
  validateContactRequest,
  validateContactStep,
  type ContactFormErrors,
  type ContactRequest,
} from "~/lib/contact-form";

const labelClass = "font-dek text-wine block text-[13px] font-semibold uppercase tracking-[0.06em]";

const hintClass = "font-dek text-ink/60 mt-1.5 text-[13px] leading-snug";

export function ContactForm() {
  const [step, setStep] = useState(0);
  const [values, setValues] = useState<ContactRequest>(EMPTY_CONTACT_REQUEST);
  const [errors, setErrors] = useState<ContactFormErrors>({});
  const [submittedAs, setSubmittedAs] = useState<"whatsapp" | "email" | null>(null);
  const [whatsappUrl, setWhatsappUrl] = useState("");
  const [mailtoUrl, setMailtoUrl] = useState("");

  const formRef = useRef<HTMLFormElement>(null);
  const stepHeadingRef = useRef<HTMLParagraphElement>(null);
  const successRef = useRef<HTMLDivElement>(null);
  const isFirstStepRender = useRef(true);

  const stepName = CONTACT_FORM_STEPS[step];

  useEffect(() => {
    if (isFirstStepRender.current) {
      isFirstStepRender.current = false;
      return;
    }

    stepHeadingRef.current?.focus();
  }, [step]);

  useEffect(() => {
    if (submittedAs) successRef.current?.focus();
  }, [submittedAs]);

  function update<K extends keyof ContactRequest>(field: K, value: ContactRequest[K]) {
    setValues((previous) => ({ ...previous, [field]: value }));

    setErrors((previous) => {
      const key = String(field);
      if (!previous[key]) return previous;

      const next = { ...previous };
      delete next[key];

      return next;
    });
  }

  function focusFirstInvalid() {
    formRef.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
  }

  function goNext() {
    const stepErrors = validateContactStep(step, values);

    if (Object.keys(stepErrors).length > 0) {
      setErrors(stepErrors);
      requestAnimationFrame(focusFirstInvalid);

      return;
    }

    setErrors({});
    setStep((current) => Math.min(current + 1, CONTACT_FORM_STEPS.length - 1));
  }

  function goBack() {
    setErrors({});
    setStep((current) => Math.max(current - 1, 0));
  }

  function submit(kind: "whatsapp" | "email") {
    const invalid = validateContactRequest(values);

    if (invalid) {
      setStep(invalid.step);
      setErrors(invalid.errors);
      requestAnimationFrame(focusFirstInvalid);

      return;
    }

    const nextWhatsappUrl = buildContactWhatsappUrl(values);
    const nextMailtoUrl = buildContactMailtoUrl(values);

    setWhatsappUrl(nextWhatsappUrl);
    setMailtoUrl(nextMailtoUrl);
    setSubmittedAs(kind);

    if (kind === "whatsapp") {
      window.open(nextWhatsappUrl, "_blank", "noopener,noreferrer");
    } else {
      window.location.href = nextMailtoUrl;
    }
  }

  function editRequest() {
    setSubmittedAs(null);
    setStep(CONTACT_FORM_STEPS.length - 1);
  }

  function fieldError(field: keyof ContactRequest) {
    return errors[String(field)];
  }

  function fieldClass(field: keyof ContactRequest) {
    return cn(
      "border-wine/20 bg-cream/40 text-ink placeholder:text-ink/35 focus:border-wine focus:ring-wine/20 w-full rounded-button border px-4 py-3 text-[15px] transition outline-none focus:ring-2",
      fieldError(field) && "border-wine ring-wine/20 ring-2",
    );
  }

  if (submittedAs) {
    return (
      <div ref={successRef} role="status" tabIndex={-1} className="scroll-mt-28 outline-none">
        <div className="bg-paper rounded-card border-wine/15 border p-6 sm:p-8">
          <p className="font-heading text-wine text-3xl uppercase leading-none sm:text-4xl">
            {submittedAs === "whatsapp" ? "Revisa WhatsApp" : "Revisa tu correo"}
          </p>

          <p className="font-dek text-ink/70 mt-4 text-[15px] leading-relaxed">
            {submittedAs === "whatsapp"
              ? "Abrimos el chat con tu solicitud lista para enviar. Revisa el mensaje y presiona enviar."
              : "Abrimos tu cliente de correo con la solicitud lista para enviar."}{" "}
            Si no se abrió, usa estos enlaces.
          </p>

          <div className="mt-6 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
            <a
              href={whatsappUrl}
              target="_blank"
              rel="noreferrer noopener"
              className="bg-wine text-cream hover:bg-wine/90 rounded-button font-display inline-flex min-h-12 items-center justify-center gap-2 px-5 text-[12px] font-semibold uppercase tracking-[0.08em] transition-colors"
            >
              <SiWhatsapp size={18} aria-hidden="true" />
              Abrir WhatsApp
            </a>
            <a
              href={mailtoUrl}
              className="border-wine text-wine hover:bg-wine hover:text-cream rounded-button font-display inline-flex min-h-12 items-center justify-center px-5 text-[12px] font-semibold uppercase tracking-[0.08em] transition-colors"
            >
              Enviar por correo
            </a>
          </div>

          <button
            type="button"
            onClick={editRequest}
            className="text-wine font-dek mt-6 text-sm font-semibold underline underline-offset-4 transition-opacity hover:opacity-70"
          >
            Editar solicitud
          </button>
        </div>
      </div>
    );
  }

  return (
    <form
      ref={formRef}
      noValidate
      onSubmit={(event) => {
        event.preventDefault();
        submit("whatsapp");
      }}
      className="bg-paper rounded-card border-wine/15 border p-6 sm:p-8"
    >
      <div className="flex items-center justify-between gap-4">
        <p
          ref={stepHeadingRef}
          tabIndex={-1}
          className="font-dek text-ink/60 scroll-mt-28 text-xs font-semibold uppercase tracking-[0.12em] outline-none"
        >
          Paso {step + 1} de {CONTACT_FORM_STEPS.length} · {stepName}
        </p>

        <div className="flex gap-1.5" aria-hidden="true">
          {CONTACT_FORM_STEPS.map((label, index) => (
            <span
              key={label}
              className={cn(
                "h-1.5 w-8 rounded-full transition-colors",
                index <= step ? "bg-wine" : "bg-wine/15",
              )}
            />
          ))}
        </div>
      </div>

      <div className="mt-6">
        {step === 0 ? (
          <div className="grid gap-5">
            <div className="grid gap-5 sm:grid-cols-2">
              <div>
                <label htmlFor="artistName" className={labelClass}>
                  Nombre artístico *
                </label>
                <input
                  id="artistName"
                  name="artistName"
                  type="text"
                  autoComplete="nickname"
                  value={values.artistName}
                  onChange={(event) => update("artistName", event.target.value)}
                  aria-invalid={fieldError("artistName") ? true : undefined}
                  aria-describedby={fieldError("artistName") ? "artistName-error" : undefined}
                  className={cn("mt-2", fieldClass("artistName"))}
                />
                {fieldError("artistName") ? (
                  <p id="artistName-error" role="alert" className="text-wine mt-1.5 text-sm">
                    {fieldError("artistName")}
                  </p>
                ) : null}
              </div>

              <div>
                <label htmlFor="realName" className={labelClass}>
                  Nombre real
                </label>
                <input
                  id="realName"
                  name="realName"
                  type="text"
                  autoComplete="name"
                  value={values.realName}
                  onChange={(event) => update("realName", event.target.value)}
                  className={cn("mt-2", fieldClass("realName"))}
                />
              </div>
            </div>

            <div>
              <label htmlFor="email" className={labelClass}>
                Correo electrónico <span className="text-ink/50 normal-case">(opcional)</span>
              </label>
              <input
                id="email"
                name="email"
                type="email"
                inputMode="email"
                autoComplete="email"
                value={values.email}
                onChange={(event) => update("email", event.target.value)}
                aria-invalid={fieldError("email") ? true : undefined}
                aria-describedby={cn("email-hint", fieldError("email") && "email-error") || undefined}
                className={cn("mt-2", fieldClass("email"))}
              />
              <p id="email-hint" className={hintClass}>
                Lo usamos solo si prefieres enviar la solicitud por correo.
              </p>
              {fieldError("email") ? (
                <p id="email-error" role="alert" className="text-wine mt-1.5 text-sm">
                  {fieldError("email")}
                </p>
              ) : null}
            </div>

            <fieldset
              aria-invalid={fieldError("service") ? true : undefined}
              aria-describedby={fieldError("service") ? "service-error" : undefined}
            >
              <legend className={labelClass}>Servicio que necesitas *</legend>

              <div className="mt-2 grid gap-2 sm:grid-cols-3">
                {SERVICE_OPTIONS.map((option) => (
                  <label
                    key={option.value}
                    className={cn(
                      "border-wine/20 rounded-button flex min-h-12 cursor-pointer items-center justify-center border px-3 text-center text-sm font-medium transition-colors focus-within:ring-wine/30 focus-within:ring-2",
                      values.service === option.value
                        ? "bg-wine text-cream border-wine"
                        : "text-wine hover:bg-wine/5 bg-paper",
                    )}
                  >
                    <input
                      type="radio"
                      name="service"
                      value={option.value}
                      checked={values.service === option.value}
                      onChange={(event) => update("service", event.target.value)}
                      className="sr-only"
                    />
                    {option.label}
                  </label>
                ))}
              </div>

              {fieldError("service") ? (
                <p id="service-error" role="alert" className="text-wine mt-1.5 text-sm">
                  {fieldError("service")}
                </p>
              ) : null}
            </fieldset>
          </div>
        ) : null}

        {step === 1 ? (
          <div className="grid gap-5">
            <div>
              <label htmlFor="description" className={labelClass}>
                Breve descripción *
              </label>
              <textarea
                id="description"
                name="description"
                rows={4}
                value={values.description}
                onChange={(event) => update("description", event.target.value)}
                aria-invalid={fieldError("description") ? true : undefined}
                aria-describedby={cn(
                  "description-hint",
                  fieldError("description") && "description-error",
                )}
                className={cn("mt-2 resize-y", fieldClass("description"))}
              />
              <p id="description-hint" className={hintClass}>
                Cuéntanos lo esencial de tu música y de tu carrera. No importa el orden.
              </p>
              {fieldError("description") ? (
                <p id="description-error" role="alert" className="text-wine mt-1.5 text-sm">
                  {fieldError("description")}
                </p>
              ) : null}
            </div>

            <div>
              <div className="flex items-baseline justify-between gap-3">
                <label htmlFor="headline" className={labelClass}>
                  Titular de la noticia *
                </label>
                <span
                  className={cn(
                    "font-dek text-xs",
                    countWords(values.headline) > MAX_HEADLINE_WORDS ? "text-wine" : "text-ink/50",
                  )}
                >
                  {countWords(values.headline)}/{MAX_HEADLINE_WORDS} palabras
                </span>
              </div>
              <input
                id="headline"
                name="headline"
                type="text"
                value={values.headline}
                onChange={(event) => update("headline", event.target.value)}
                aria-invalid={fieldError("headline") ? true : undefined}
                aria-describedby={cn("headline-hint", fieldError("headline") && "headline-error")}
                className={cn("mt-2", fieldClass("headline"))}
              />
              <p id="headline-hint" className={hintClass}>
                Un titular breve que destaque lo más importante. Si no lo tienes, lo armamos
                nosotros.
              </p>
              {fieldError("headline") ? (
                <p id="headline-error" role="alert" className="text-wine mt-1.5 text-sm">
                  {fieldError("headline")}
                </p>
              ) : null}
            </div>

            <div className="grid gap-5 sm:grid-cols-2">
              <div>
                <label htmlFor="musicUrl" className={labelClass}>
                  Link de tu música *
                </label>
                <input
                  id="musicUrl"
                  name="musicUrl"
                  type="text"
                  inputMode="url"
                  placeholder="https://open.spotify.com/…"
                  value={values.musicUrl}
                  onChange={(event) => update("musicUrl", event.target.value)}
                  aria-invalid={fieldError("musicUrl") ? true : undefined}
                  aria-describedby={fieldError("musicUrl") ? "musicUrl-error" : undefined}
                  className={cn("mt-2", fieldClass("musicUrl"))}
                />
                {fieldError("musicUrl") ? (
                  <p id="musicUrl-error" role="alert" className="text-wine mt-1.5 text-sm">
                    {fieldError("musicUrl")}
                  </p>
                ) : null}
              </div>

              <div>
                <label htmlFor="mediaUrl" className={labelClass}>
                  Fotografías y/o videos *
                </label>
                <input
                  id="mediaUrl"
                  name="mediaUrl"
                  type="text"
                  inputMode="url"
                  placeholder="Link de carpeta Drive"
                  value={values.mediaUrl}
                  onChange={(event) => update("mediaUrl", event.target.value)}
                  aria-invalid={fieldError("mediaUrl") ? true : undefined}
                  aria-describedby={cn(
                    "mediaUrl-hint",
                    fieldError("mediaUrl") && "mediaUrl-error",
                  )}
                  className={cn("mt-2", fieldClass("mediaUrl"))}
                />
                <p id="mediaUrl-hint" className={hintClass}>
                  Enlaza una carpeta con fotos o videos para la publicación.
                </p>
                {fieldError("mediaUrl") ? (
                  <p id="mediaUrl-error" role="alert" className="text-wine mt-1.5 text-sm">
                    {fieldError("mediaUrl")}
                  </p>
                ) : null}
              </div>
            </div>

            <fieldset
              aria-invalid={fieldError("publicity") ? true : undefined}
              aria-describedby={fieldError("publicity") ? "publicity-error" : undefined}
            >
              <legend className={labelClass}>¿Cómo te gustaría que fuese la publicidad? *</legend>

              <div className="mt-2 grid gap-2 sm:grid-cols-2">
                {PUBLICITY_OPTIONS.map((option) => (
                  <label
                    key={option.value}
                    className={cn(
                      "border-wine/20 rounded-button flex min-h-12 cursor-pointer items-center justify-center border px-3 text-center text-sm font-medium transition-colors focus-within:ring-wine/30 focus-within:ring-2",
                      values.publicity === option.value
                        ? "bg-wine text-cream border-wine"
                        : "text-wine hover:bg-wine/5 bg-paper",
                    )}
                  >
                    <input
                      type="radio"
                      name="publicity"
                      value={option.value}
                      checked={values.publicity === option.value}
                      onChange={(event) => update("publicity", event.target.value)}
                      className="sr-only"
                    />
                    {option.label}
                  </label>
                ))}
              </div>

              {fieldError("publicity") ? (
                <p id="publicity-error" role="alert" className="text-wine mt-1.5 text-sm">
                  {fieldError("publicity")}
                </p>
              ) : null}
            </fieldset>
          </div>
        ) : null}

        {step === 2 ? (
          <div className="grid gap-5">
            <div>
              <label htmlFor="date" className={labelClass}>
                {dateFieldLabel(values.service)} *
              </label>
              <input
                id="date"
                name="date"
                type="date"
                min={todayInputValue()}
                value={values.date}
                onChange={(event) => update("date", event.target.value)}
                aria-invalid={fieldError("date") ? true : undefined}
                aria-describedby={cn("date-hint", fieldError("date") && "date-error")}
                className={cn("mt-2 max-w-xs", fieldClass("date"))}
              />
              <p id="date-hint" className={hintClass}>
                {values.service === "cobertura-evento"
                  ? "Indícanos la fecha del evento que quieres cubrir."
                  : "Es una fecha ideal: coordinamos la publicación contigo."}
              </p>
              {fieldError("date") ? (
                <p id="date-error" role="alert" className="text-wine mt-1.5 text-sm">
                  {fieldError("date")}
                </p>
              ) : null}
            </div>

            <div className="border-wine/15 bg-cream/50 rounded-card border p-4">
              <p className="font-dek text-wine text-[11px] font-semibold uppercase tracking-[0.12em]">
                Resumen de tu solicitud
              </p>
              <dl className="font-dek text-ink/75 mt-2 grid gap-1 text-sm sm:grid-cols-2">
                <div className="flex gap-1.5">
                  <dt className="font-semibold">Servicio:</dt>
                  <dd>{optionLabel(SERVICE_OPTIONS, values.service) || "—"}</dd>
                </div>
                <div className="flex gap-1.5">
                  <dt className="font-semibold">Artista:</dt>
                  <dd>{values.artistName.trim() || "—"}</dd>
                </div>
                <div className="flex gap-1.5">
                  <dt className="font-semibold">Publicidad:</dt>
                  <dd>{optionLabel(PUBLICITY_OPTIONS, values.publicity) || "—"}</dd>
                </div>
                <div className="flex gap-1.5">
                  <dt className="font-semibold">Fecha:</dt>
                  <dd>{values.date ? formatContactDate(values.date) : "—"}</dd>
                </div>
              </dl>
            </div>

            <div>
              <label className="font-dek text-ink/75 flex items-start gap-3 text-sm leading-snug">
                <input
                  type="checkbox"
                  name="consent"
                  checked={values.consent}
                  onChange={(event) => update("consent", event.target.checked)}
                  aria-invalid={fieldError("consent") ? true : undefined}
                  aria-describedby={fieldError("consent") ? "consent-error" : undefined}
                  className="accent-wine mt-0.5 size-4 shrink-0"
                />
                <span>
                  Acepto el tratamiento de mis datos personales según la{" "}
                  <Link
                    to="/privacidad"
                    target="_blank"
                    rel="noreferrer noopener"
                    className="text-wine underline underline-offset-2"
                  >
                    política de privacidad
                  </Link>
                  .
                </span>
              </label>
              {fieldError("consent") ? (
                <p id="consent-error" role="alert" className="text-wine mt-1.5 text-sm">
                  {fieldError("consent")}
                </p>
              ) : null}
            </div>

            <p className="font-dek text-ink/55 text-[13px] leading-snug">
              La publicación se agenda de 2 a 10 días hábiles desde la aprobación del diseño.
            </p>
          </div>
        ) : null}
      </div>

      <div className="mt-6 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
        {step > 0 ? (
          <Button type="button" variant="ghost" onClick={goBack}>
            ← Atrás
          </Button>
        ) : null}

        <div className="flex flex-col gap-3 sm:ml-auto sm:flex-row">
          {step < CONTACT_FORM_STEPS.length - 1 ? (
            <Button type="button" onClick={goNext}>
              Continuar →
            </Button>
          ) : (
            <>
              <Button type="submit">
                <SiWhatsapp size={18} aria-hidden="true" />
                Enviar por WhatsApp
              </Button>
              <Button type="button" variant="secondary" onClick={() => submit("email")}>
                Enviar por correo
              </Button>
            </>
          )}
        </div>
      </div>
    </form>
  );
}
