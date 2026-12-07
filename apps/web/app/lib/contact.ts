/**
 * Datos de contacto públicos de UP10.
 *
 * Se centralizan aquí para que footer, Nosotros y las próximas secciones de
 * contacto usen el mismo correo y teléfono. Cuando se construya la sección de
 * Contacto se moverán al CMS (`Ajustes UP10 > Contacto`).
 */
export const CONTACT = {
  email: "prensa@up10.cl",
  emailHref: "mailto:prensa@up10.cl",
  whatsappNumber: "56988177778",
  whatsappDisplay: "+56 9 8817 7778",
  whatsappHref: "https://wa.me/56988177778",
} as const;
