"use client";

import { useRouter } from "next/navigation";
import { createContext, useContext, useEffect, useState } from "react";
import { cerrarSesion as salir, restaurarSesion, type Sesion } from "./api";

interface Contexto {
  sesion: Sesion | null;
  cargando: boolean;
  esAdministrador: boolean;
  salir: () => Promise<void>;
}

const ContextoSesion = createContext<Contexto>({
  sesion: null,
  cargando: true,
  esAdministrador: false,
  salir: async () => {},
});

export function ProveedorSesion({ children }: { children: React.ReactNode }) {
  const [sesion, setSesion] = useState<Sesion | null>(null);
  const [cargando, setCargando] = useState(true);
  const router = useRouter();

  useEffect(() => {
    let vigente = true;

    restaurarSesion().then((restaurada) => {
      if (!vigente) return;
      setSesion(restaurada);
      setCargando(false);
      if (!restaurada) router.replace("/login");
    });

    return () => {
      vigente = false;
    };
  }, [router]);

  const valor: Contexto = {
    sesion,
    cargando,
    esAdministrador: sesion?.rol === "ADMINISTRADOR",
    salir: async () => {
      try {
        await salir();
      } catch {
        // se cierra la sesión local aunque falle la API
      } finally {
        setSesion(null);
        setCargando(false);
        router.replace("/login");
      }
    },
  };

  return <ContextoSesion.Provider value={valor}>{children}</ContextoSesion.Provider>;
}

export const useSesion = () => useContext(ContextoSesion);
