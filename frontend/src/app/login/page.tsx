"use client";

import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { ErrorApi, iniciarSesion } from "@/lib/api";

export default function PaginaLogin() {
  const router = useRouter();
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);

  useEffect(() => {
    if (new URLSearchParams(window.location.search).get("motivo") === "sesion-expirada") {
      setError("La sesión expiró.");
    }
  }, []);

  async function enviar(evento: React.FormEvent) {
    evento.preventDefault();
    setError(null);
    setEnviando(true);
    try {
      await iniciarSesion(email, password);
      router.replace("/");
    } catch (e) {
      setError(e instanceof ErrorApi ? e.message : "No se pudo conectar con el servidor.");
      setEnviando(false);
    }
  }

  return (
    <main className="flex min-h-screen items-center justify-center p-4">
      <div className="w-full max-w-xs">
        <h1 className="mb-4 text-center text-lg font-semibold">ERP Pyme</h1>
        <form onSubmit={enviar} className="tarjeta space-y-3 p-4" noValidate>
          <div>
            <label htmlFor="email" className="etiqueta-campo">Correo</label>
            <input
              id="email"
              type="email"
              autoComplete="username"
              autoFocus
              className="campo"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
            />
          </div>
          <div>
            <label htmlFor="password" className="etiqueta-campo">Contraseña</label>
            <input
              id="password"
              type="password"
              autoComplete="current-password"
              className="campo"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
            />
          </div>
          {error && <p className="text-red-700">{error}</p>}
          <button type="submit" className="boton boton-primario w-full" disabled={enviando}>
            {enviando ? "Ingresando…" : "Ingresar"}
          </button>
        </form>
      </div>
    </main>
  );
}
