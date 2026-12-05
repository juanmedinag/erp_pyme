/**
 * Cliente HTTP de la API.
 *
 * El access token se guarda solo en memoria; al recargar la página se pide
 * uno nuevo con la cookie de renovación.
 */

const BASE = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8100/api";

const CLAVE_SESION = "erppyme.sesion";
let accesoEnMemoria: string | null = null;

export interface Sesion {
  usuarioId: number;
  email: string;
  nombre: string;
  rol: "ADMINISTRADOR" | "OPERADOR";
}

export class ErrorApi extends Error {
  constructor(
    readonly estado: number,
    readonly codigo: string,
    mensaje: string,
    readonly campos?: Record<string, string>,
  ) {
    super(mensaje);
  }
}

export const almacen = {
  acceso: () => accesoEnMemoria,
  sesion: (): Sesion | null => {
    if (typeof window === "undefined") return null;
    const crudo = localStorage.getItem(CLAVE_SESION);
    if (!crudo) return null;
    try {
      return JSON.parse(crudo) as Sesion;
    } catch {
      localStorage.removeItem(CLAVE_SESION);
      return null;
    }
  },
  guardar(datos: Sesion & { accessToken: string }) {
    const { accessToken, ...sesion } = datos;
    accesoEnMemoria = accessToken;
    localStorage.setItem(CLAVE_SESION, JSON.stringify(sesion));
  },
  limpiar() {
    accesoEnMemoria = null;
    if (typeof window !== "undefined") localStorage.removeItem(CLAVE_SESION);
  },
};

type ResultadoRenovacion = "RENOVADA" | "EXPIRADA" | "NO_DISPONIBLE";

// Evita varias renovaciones simultáneas.
let renovacionEnCurso: Promise<ResultadoRenovacion> | null = null;

async function renovarSesion(): Promise<ResultadoRenovacion> {
  renovacionEnCurso ??= (async () => {
    try {
      const respuesta = await fetch(`${BASE}/auth/refrescar`, {
        method: "POST",
        credentials: "include",
      });
      if (!respuesta.ok) {
        return respuesta.status === 401 || respuesta.status === 422
          ? "EXPIRADA"
          : "NO_DISPONIBLE";
      }
      almacen.guardar(await respuesta.json());
      return "RENOVADA";
    } catch {
      return "NO_DISPONIBLE";
    } finally {
      renovacionEnCurso = null;
    }
  })();

  return renovacionEnCurso;
}

function cerrarSesionExpirada() {
  almacen.limpiar();
  if (typeof window !== "undefined" && !window.location.pathname.startsWith("/login")) {
    window.location.replace("/login?motivo=sesion-expirada");
  }
}

function errorSesionExpirada() {
  cerrarSesionExpirada();
  return new ErrorApi(401, "SESION_EXPIRADA", "Tu sesión expiró. Vuelve a ingresar.");
}

export async function restaurarSesion(): Promise<Sesion | null> {
  const guardada = almacen.sesion();
  if (accesoEnMemoria) return guardada;

  const resultado = await renovarSesion();
  if (resultado === "RENOVADA") return almacen.sesion();
  if (resultado === "EXPIRADA") {
    almacen.limpiar();
    return null;
  }

  // Si el backend no responde se mantiene la sesión guardada.
  return guardada;
}

async function recuperarSesion(reintentar: boolean): Promise<void> {
  if (!reintentar) throw errorSesionExpirada();
  const resultado = await renovarSesion();
  if (resultado === "RENOVADA") return;
  if (resultado === "EXPIRADA") throw errorSesionExpirada();
  throw new ErrorApi(
    503,
    "RENOVACION_NO_DISPONIBLE",
    "No pudimos renovar tu sesión. Revisa tu conexión e intenta nuevamente.",
  );
}

interface Opciones {
  metodo?: "GET" | "POST" | "PUT" | "PATCH" | "DELETE";
  cuerpo?: unknown;
  /** Interno: evita reintentar en bucle. */
  reintentar?: boolean;
}

export async function api<T>(ruta: string, opciones: Opciones = {}): Promise<T> {
  const { metodo = "GET", cuerpo, reintentar = true } = opciones;

  let respuesta: Response;
  try {
    respuesta = await fetch(`${BASE}${ruta}`, {
      method: metodo,
      credentials: "include",
      headers: {
        ...(cuerpo !== undefined ? { "Content-Type": "application/json" } : {}),
        ...(accesoEnMemoria ? { Authorization: `Bearer ${accesoEnMemoria}` } : {}),
      },
      body: cuerpo !== undefined ? JSON.stringify(cuerpo) : undefined,
    });
  } catch {
    throw new ErrorApi(0, "SIN_CONEXION", "No pudimos conectar con el servidor.");
  }

  if (respuesta.status === 401) {
    await recuperarSesion(reintentar);
    return api<T>(ruta, { ...opciones, reintentar: false });
  }

  if (respuesta.status === 204) return undefined as T;

  const texto = await respuesta.text();
  const datos = texto ? JSON.parse(texto) : null;

  if (!respuesta.ok) {
    throw new ErrorApi(
      respuesta.status,
      datos?.codigo ?? "ERROR",
      datos?.mensaje ?? "No pudimos completar la operación",
      datos?.campos,
    );
  }

  return datos as T;
}

export async function iniciarSesion(email: string, password: string): Promise<Sesion> {
  let respuesta: Response;
  try {
    respuesta = await fetch(`${BASE}/auth/login`, {
      method: "POST",
      credentials: "include",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ email, password }),
    });
  } catch {
    throw new ErrorApi(0, "SIN_CONEXION", "No pudimos conectar con el servidor.");
  }

  const texto = await respuesta.text();
  const datos = texto ? JSON.parse(texto) : null;

  if (!respuesta.ok) {
    throw new ErrorApi(
      respuesta.status,
      datos?.codigo ?? "ERROR",
      datos?.mensaje ?? "No pudimos iniciar tu sesión",
      datos?.campos,
    );
  }

  almacen.guardar(datos);
  return datos as Sesion;
}

export async function cerrarSesion() {
  try {
    await api("/auth/logout", { metodo: "POST" });
  } finally {
    almacen.limpiar();
  }
}

export interface Pagina<T> {
  contenido: T[];
  totalElementos: number;
  totalPaginas: number;
  pagina: number;
  porPagina: number;
}

// Tipos de la API

export interface Categoria {
  id: number;
  nombre: string;
  descripcion: string | null;
  activo: boolean;
  totalProductos: number;
  creadoEn: string;
}

export interface Producto {
  id: number;
  idCategoria: number;
  categoria: string;
  sku: string;
  nombre: string;
  descripcion: string | null;
  unidadMedida: string;
  stockActual: number;
  puntoReorden: number;
  precioCompra: number;
  precioVenta: number;
  activo: boolean;
  requiereReposicion: boolean;
  creadoEn: string;
  actualizadoEn: string;
}

export type TipoMovimiento = "ENTRADA" | "SALIDA" | "DEVOLUCION" | "AJUSTE";

export interface Movimiento {
  id: number;
  idProducto: number;
  producto: string;
  sku: string;
  unidadMedida: string;
  tipo: TipoMovimiento;
  cantidad: number;
  /** Cantidad con signo según el tipo. */
  efecto: number;
  stockAnterior: number;
  stockPosterior: number;
  precioUnitario: number | null;
  motivo: string | null;
  referencia: string | null;
  usuario: string | null;
  creadoEn: string;
}

/** Resultado de la validación del punto de reorden. */
export interface Reposicion {
  estado: "ok" | "warning";
  mensaje: string;
  stockActual: number;
  puntoReorden: number;
  faltante: number;
}

export interface MovimientoRegistrado {
  movimiento: Movimiento;
  reposicion: Reposicion;
}

export interface ProductoPorReponer {
  id: number;
  sku: string;
  nombre: string;
  unidadMedida: string;
  stockActual: number;
  puntoReorden: number;
  faltante: number;
  idCategoria: number;
  categoria: string;
}

export interface Tablero {
  totalProductos: number;
  productosActivos: number;
  productosPorReponer: number;
  productosSinStock: number;
  valorInventario: number;
  totalCategorias: number;
  movimientos: Record<TipoMovimiento, number>;
  reposicion: ProductoPorReponer[];
  ultimosMovimientos: Movimiento[];
}
