import { z } from "zod";

import { CONTACT } from "./contact";

/**
 * Brief de solicitud de servicios de UP10.
 *
 * Replica los campos del formulario de Whatsform que usaba el cliente, pero con
 * la identidad del sitio. No hay backend: el envío se resuelve abriendo WhatsApp
 * (o el cliente de correo) con el mensaje ya armado.
 */

export const SERVICE_OPTIONS = [
  { value: "artista", label: "Artista" },
  { value: "cobertura-evento", label: "Cobertura de evento" },
  { value: "socio", label: "Socio" },
] as const;

export const PUBLICITY_OPTIONS = [
  { value: "solo-up10", label: "Solo en UP10" },
  { value: "colaboracion", label: "En colaboración" },
] as const;

export const CONTACT_FORM_STEPS = ["Sobre ti", "Tu música", "Publicación"] as const;

export type ContactFormStep = (typeof CONTACT_FORM_STEPS)[number];

export type ContactRequest = {
  artistName: string;
  realName: string;
  email: string;
  service: string;
  description: string;
  headline: string;
  musicUrl: string;
  mediaUrl: string;
  publicity: string;
  date: string;
  consent: boolean;
};

export const EMPTY_CONTACT_REQUEST: ContactRequest = {
  artistName: "",
  realName: "",
  email: "",
  service: "",
  description: "",
  headline: "",
  musicUrl: "",
  mediaUrl: "",
  publicity: "",
  date: "",
  consent: false,
};

export type ContactFormErrors = Record<string, string>;

const MAX_HEADLINE_WORDS = 10;

function isHttpUrl(value: string) {
  try {
    const url = new URL(value);
    return (url.protocol === "http:" || url.protocol === "https:") && url.hostname.includes(".");
  } catch {
    return false;
  }
}

/** Acepta "spotify.com/x" y lo convierte en una URL válida. */
export function normalizeContactUrl(value: string) {
  const trimmed = value.trim();

  if (!trimmed) return "";
  if (/^https?:\/\//i.test(trimmed)) return trimmed;

  return `https://${trimmed}`;
}

export function countWords(value: string) {
  return value.trim().split(/\s+/).filter(Boolean).length;
}

function todayInputValue() {
  const now = new Date();
  const offset = now.getTimezoneOffset() * 60_000;

  return new Date(now.getTime() - offset).toISOString().slice(0, 10);
}

export function formatContactDate(value: string) {
  const date = new Date(`${value}T00:00:00`);

  if (Number.isNaN(date.getTime())) return value;

  return new Intl.DateTimeFormat("es-CL", {
    day: "numeric",
    month: "long",
    year: "numeric",
  }).format(date);
}

export function dateFieldLabel(service: string) {
  return service === "cobertura-evento" ? "Fecha del evento" : "Fecha ideal de publicación";
}

export function optionLabel(
  options: ReadonlyArray<{ value: string; label: string }>,
  value: string,
) {
  return options.find((option) => option.value === value)?.label ?? value;
}

const urlField = (message: string) =>
  z
    .string()
    .trim()
    .min(1, message)
    .transform(normalizeContactUrl)
    .refine(isHttpUrl, "Revisa el enlace: debe empezar con http:// o https://.");

const contactStepSchemas = [
  z.object({
    artistName: z.string().trim().min(2, "Escribe tu nombre artístico.").max(120),
    realName: z.string().trim().max(120).optional(),
    email: z
      .string()
      .trim()
      .refine((value) => value === "" || z.email().safeParse(value).success, "Revisa tu correo."),
    service: z.enum(
      SERVICE_OPTIONS.map((option) => option.value) as [string, ...string[]],
      { message: "Elige el servicio que necesitas." },
    ),
  }),
  z.object({
    description: z
      .string()
      .trim()
      .min(10, "Cuéntanos un poco más: al menos 10 caracteres.")
      .max(1200, "La descripción no puede superar los 1200 caracteres."),
    headline: z
      .string()
      .trim()
      .min(3, "Escribe un titular para tu noticia.")
      .refine(
        (value) => countWords(value) <= MAX_HEADLINE_WORDS,
        `El titular debe tener ${MAX_HEADLINE_WORDS} palabras como máximo.`,
      ),
    musicUrl: urlField("Agrega el link de tu música."),
    mediaUrl: urlField("Agrega el link de tus fotografías o videos."),
    publicity: z.enum(
      PUBLICITY_OPTIONS.map((option) => option.value) as [string, ...string[]],
      { message: "Elige cómo quieres que sea la publicidad." },
    ),
  }),
  z.object({
    date: z
      .string()
      .trim()
      .min(1, "Elige una fecha.")
      .refine(
        (value) => /*
          La fecha debe ser hoy o posterior. Se compara como fecha local para no
          depender de la zona horaria del servidor.
        */ value >= todayInputValue(),
        "Elige una fecha de hoy en adelante.",
      ),
    consent: z.boolean().refine((value) => value, "Debes aceptar el tratamiento de tus datos."),
  }),
] as const;

type ParseResultLike = {
  success: boolean;
  error?: { flatten: () => { fieldErrors: Record<string, string[] | undefined> } };
};

function toErrors(result: ParseResultLike): ContactFormErrors {
  if (result.success || !result.error) return {};

  const fieldErrors = result.error.flatten().fieldErrors;

  return Object.fromEntries(
    Object.entries(fieldErrors).map(([field, messages]) => [
      field,
      messages?.[0] ?? "Revisa este campo.",
    ]),
  );
}

export function validateContactStep(step: number, request: ContactRequest): ContactFormErrors {
  const schema = contactStepSchemas[step];
  if (!schema) return {};

  return toErrors(schema.safeParse(request));
}

/** Devuelve los errores del primer paso inválido, o `null` si todo está bien. */
export function validateContactRequest(
  request: ContactRequest,
): { step: number; errors: ContactFormErrors } | null {
  for (let step = 0; step < contactStepSchemas.length; step += 1) {
    const errors = validateContactStep(step, request);

    if (Object.keys(errors).length > 0) return { step, errors };
  }

  return null;
}

export function buildContactMessage(request: ContactRequest) {
  const lines = [
    "Hola UP10, quiero solicitar una propuesta.",
    "",
    `Servicio: ${optionLabel(SERVICE_OPTIONS, request.service)}`,
    `Nombre artístico: ${request.artistName.trim()}`,
    request.realName.trim() ? `Nombre real: ${request.realName.trim()}` : null,
    request.email.trim() ? `Correo: ${request.email.trim()}` : null,
    "",
    `Descripción: ${request.description.trim()}`,
    `Titular: ${request.headline.trim()}`,
    `Música: ${normalizeContactUrl(request.musicUrl)}`,
    `Fotografías y videos: ${normalizeContactUrl(request.mediaUrl)}`,
    `Publicidad: ${optionLabel(PUBLICITY_OPTIONS, request.publicity)}`,
    `${dateFieldLabel(request.service)}: ${formatContactDate(request.date)}`,
    "",
    "Enviado desde up10.cl/contacto",
  ];

  return lines.filter((line) => line !== null).join("\n");
}

export function buildContactWhatsappUrl(request: ContactRequest) {
  const message = buildContactMessage(request);

  return `https://wa.me/${CONTACT.whatsappNumber}?text=${encodeURIComponent(message)}`;
}

export function buildContactMailtoUrl(request: ContactRequest) {
  const subject = `Solicitud de propuesta — ${request.artistName.trim()}`;
  const body = buildContactMessage(request);

  return `mailto:${CONTACT.email}?subject=${encodeURIComponent(subject)}&body=${encodeURIComponent(body)}`;
}

export { todayInputValue, MAX_HEADLINE_WORDS };
