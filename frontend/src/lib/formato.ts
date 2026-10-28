// Formato de montos y fechas para Chile.

const PESOS = new Intl.NumberFormat("es-CL", {
  style: "currency",
  currency: "CLP",
  maximumFractionDigits: 0,
});

const NUMERO = new Intl.NumberFormat("es-CL", { maximumFractionDigits: 2 });

export const pesos = (valor: number | string | null | undefined) =>
  valor === null || valor === undefined ? "—" : PESOS.format(Number(valor));

export const numero = (valor: number | string | null | undefined) =>
  valor === null || valor === undefined ? "—" : NUMERO.format(Number(valor));

export function fecha(valor: string | null | undefined) {
  if (!valor) return "—";
  const d = new Date(valor.length <= 10 ? `${valor}T00:00:00` : valor);
  if (Number.isNaN(d.getTime())) return "—";
  return `${dos(d.getDate())}-${dos(d.getMonth() + 1)}-${d.getFullYear()}`;
}

export function fechaHora(valor: string | null | undefined) {
  if (!valor) return "—";
  const d = new Date(valor);
  if (Number.isNaN(d.getTime())) return "—";
  return `${dos(d.getDate())}-${dos(d.getMonth() + 1)}-${d.getFullYear()} `
    + `${dos(d.getHours())}:${dos(d.getMinutes())}`;
}

/** Fecha actual en Chile (AAAA-MM-DD). */
export function hoyIsoChile(fechaBase = new Date()) {
  const partes = new Intl.DateTimeFormat("en-CA", {
    timeZone: "America/Santiago", year: "numeric", month: "2-digit", day: "2-digit",
  }).formatToParts(fechaBase);
  const valor = (tipo: Intl.DateTimeFormatPartTypes) =>
    partes.find((parte) => parte.type === tipo)?.value ?? "";
  return `${valor("year")}-${valor("month")}-${valor("day")}`;
}

/** DD-MM-AAAA -> AAAA-MM-DD */
export function fechaChilenaAiso(valor: string) {
  if (/^\d{4}-\d{2}-\d{2}$/.test(valor)) return valor;
  const coincidencia = valor.match(/^(\d{2})-(\d{2})-(\d{4})$/);
  return coincidencia ? `${coincidencia[3]}-${coincidencia[2]}-${coincidencia[1]}` : valor;
}

const dos = (valor: number) => String(valor).padStart(2, "0");

/** "2026-08" -> "Agosto 2026" */
export function periodoLargo(periodo: string) {
  const [anio, mes] = periodo.split("-").map(Number);
  if (!anio || !mes) return periodo;
  const nombre = new Date(anio, mes - 1, 1)
    .toLocaleDateString("es-CL", { month: "long", year: "numeric" });
  return nombre.charAt(0).toUpperCase() + nombre.slice(1);
}

export const periodoActual = () => hoyIsoChile().slice(0, 7);
