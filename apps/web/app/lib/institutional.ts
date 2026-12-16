import { CONTACT } from "./contact";

export const institutionalPages = {
  nosotros: {
    title: "Nosotros",
    description: "Quiénes somos, nuestra historia y nuestros proyectos.",
  },
  podcast: {
    title: "UP10 Podcast",
    description: "Conversaciones sobre música, creatividad e industria.",
  },
  contacto: {
    title: "Contacto",
    description: `Escríbenos a ${CONTACT.email} o al ${CONTACT.whatsappDisplay}.`,
  },
  privacidad: {
    title: "Política de privacidad",
    description: "Tratamiento de datos personales conforme a la Ley 21.719.",
  },
  terminos: {
    title: "Términos de uso",
    description: "Condiciones de uso del sitio UP10.CL.",
  },
} as const;

export type InstitutionalSlug = keyof typeof institutionalPages;

export function institutionalPage(slug: string) {
  return institutionalPages[slug as InstitutionalSlug] ?? { title: slug, description: "" };
}
