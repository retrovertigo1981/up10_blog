import { describe, expect, it } from "vitest";

import {
  EMPTY_CONTACT_REQUEST,
  buildContactMailtoUrl,
  buildContactMessage,
  buildContactWhatsappUrl,
  countWords,
  dateFieldLabel,
  formatContactDate,
  normalizeContactUrl,
  validateContactRequest,
  validateContactStep,
  type ContactRequest,
} from "./contact-form";

function inputDateFromNow(days: number) {
  const date = new Date();
  const offset = date.getTimezoneOffset() * 60_000;
  date.setDate(date.getDate() + days);

  return new Date(date.getTime() - offset).toISOString().slice(0, 10);
}

const validDate = inputDateFromNow(30);

const validRequest: ContactRequest = {
  artistName: "La Prueba",
  realName: "Ana Pérez",
  email: "ana@example.com",
  service: "artista",
  description: "Proyecto musical de prueba con una descripción suficientemente larga.",
  headline: "Nuevo single de prueba",
  musicUrl: "open.spotify.com/track/abc",
  mediaUrl: "drive.google.com/drive/folders/abc",
  publicity: "solo-up10",
  date: validDate,
  consent: true,
};

describe("contact-form", () => {
  it("normaliza enlaces sin protocolo", () => {
    expect(normalizeContactUrl("spotify.com/track/1")).toBe("https://spotify.com/track/1");
    expect(normalizeContactUrl("https://open.spotify.com/track/1")).toBe(
      "https://open.spotify.com/track/1",
    );
    expect(normalizeContactUrl("   ")).toBe("");
  });

  it("cuenta palabras del titular", () => {
    expect(countWords("  Nuevo   single de prueba ")).toBe(4);
    expect(countWords("")).toBe(0);
  });

  it("valida el primer paso", () => {
    const errors = validateContactStep(0, EMPTY_CONTACT_REQUEST);

    expect(errors.artistName).toBeTruthy();
    expect(errors.service).toBeTruthy();
    expect(errors.email).toBeUndefined();
  });

  it("rechaza un correo inválido y enlaces inválidos", () => {
    expect(validateContactStep(0, { ...EMPTY_CONTACT_REQUEST, email: "no-es-correo" }).email).toBe(
      "Revisa tu correo.",
    );

    const errors = validateContactStep(1, {
      ...EMPTY_CONTACT_REQUEST,
      description: "Descripción suficientemente larga.",
      headline: "Un titular",
      musicUrl: "sin-espacios",
      mediaUrl: "https://",
      publicity: "solo-up10",
    });

    expect(errors.musicUrl).toBeTruthy();
    expect(errors.mediaUrl).toBeTruthy();
  });

  it("limita el titular a 10 palabras", () => {
    const errors = validateContactStep(1, {
      ...validRequest,
      headline: "uno dos tres cuatro cinco seis siete ocho nueve diez once",
    });

    expect(errors.headline).toContain("10 palabras");
  });

  it("exige una fecha desde hoy y el consentimiento", () => {
    const errors = validateContactStep(2, {
      ...validRequest,
      date: inputDateFromNow(-1),
      consent: false,
    });

    expect(errors.date).toBeTruthy();
    expect(errors.consent).toBeTruthy();
  });

  it("detecta el primer paso inválido", () => {
    const missing = validateContactRequest({ ...EMPTY_CONTACT_REQUEST });
    expect(missing?.step).toBe(0);

    const validFirstStep = validateContactRequest({
      ...EMPTY_CONTACT_REQUEST,
      artistName: "La Prueba",
      service: "artista",
    });
    expect(validFirstStep?.step).toBe(1);

    expect(validateContactRequest(validRequest)).toBeNull();
  });

  it("arma el mensaje y los enlaces de envío", () => {
    const message = buildContactMessage(validRequest);

    expect(message).toContain("Servicio: Artista");
    expect(message).toContain("Nombre artístico: La Prueba");
    expect(message).toContain("Correo: ana@example.com");
    expect(message).toContain("Música: https://open.spotify.com/track/abc");
    expect(message).toContain(formatContactDate(validDate));
    expect(message).toContain("Enviado desde up10.cl/contacto");

    const whatsapp = buildContactWhatsappUrl(validRequest);
    expect(whatsapp.startsWith("https://wa.me/56988177778?text=")).toBe(true);
    expect(decodeURIComponent(whatsapp.split("text=")[1] ?? "")).toBe(message);

    const mailto = buildContactMailtoUrl(validRequest);
    expect(mailto.startsWith("mailto:prensa@up10.cl?subject=")).toBe(true);
    expect(decodeURIComponent(mailto)).toContain("Solicitud de propuesta — La Prueba");
    expect(decodeURIComponent(mailto)).toContain(message);
  });

  it("omite los campos opcionales vacíos", () => {
    const message = buildContactMessage({ ...validRequest, realName: "", email: "" });

    expect(message).not.toContain("Nombre real:");
    expect(message).not.toContain("Correo:");
  });

  it("cambia la etiqueta de la fecha según el servicio", () => {
    expect(dateFieldLabel("cobertura-evento")).toBe("Fecha del evento");
    expect(dateFieldLabel("artista")).toBe("Fecha ideal de publicación");
  });
});
