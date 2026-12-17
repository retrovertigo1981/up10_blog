import { AGENCY } from "~/lib/agency";

/**
 * Firma de la agencia en el footer.
 *
 * Mantiene la marca igual que en el resto de los proyectos (JetBrains Mono
 * 800, mayúsculas y punto final naranja) con los colores de UP10 para que
 * conviva con el resto del sitio.
 */
export function AgencySignature() {
  return (
    <p className="font-ui text-ink/60 text-center text-[13px] whitespace-nowrap">
      Desarrollado por{" "}
      <a
        href={AGENCY.url}
        target="_blank"
        rel="noopener noreferrer"
        className="font-jetbrains text-wine inline-flex min-h-6 items-center text-xs font-extrabold tracking-[0.12em] uppercase underline-offset-4 hover:underline"
      >
        {AGENCY.name}
        <span className="text-[#F05500]">.</span>
      </a>
    </p>
  );
}
