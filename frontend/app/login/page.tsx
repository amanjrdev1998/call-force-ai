"use client";

import { useState } from "react";
import { useRouter } from "next/navigation";
import { apiPost, saveAuth, ApiError } from "@/lib/api";
import type { LoginResponse } from "@/lib/types";

const TEST_LOGINS = [
  { email: "super@callforce.test", role: "Super Admin" },
  { email: "finance@callforce.test", role: "Finance" },
  { email: "support@callforce.test", role: "Support" },
];

export default function LoginPage() {
  const router = useRouter();
  const [email, setEmail] = useState("super@callforce.test");
  const [password, setPassword] = useState("password123");
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(false);

  async function onSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError("");
    setLoading(true);
    try {
      const data = await apiPost<LoginResponse>("/auth/login", { email, password });
      saveAuth(data);
      router.push("/dashboard");
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Login failed. Please try again.");
    } finally {
      setLoading(false);
    }
  }

  return (
    <div className="login-wrap">
      <div className="login-card">
        <h1>Call Force AI</h1>
        <p className="muted center" style={{ padding: "0 0 16px" }}>
          Super-admin panel — sign in to continue
        </p>
        {error && <div className="error">{error}</div>}
        <form onSubmit={onSubmit}>
          <div style={{ marginBottom: 14 }}>
            <label htmlFor="email">Email</label>
            <input
              id="email"
              type="email"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              required
              autoComplete="email"
            />
          </div>
          <div style={{ marginBottom: 18 }}>
            <label htmlFor="password">Password</label>
            <input
              id="password"
              type="password"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              required
              autoComplete="current-password"
            />
          </div>
          <button className="btn primary" type="submit" disabled={loading} style={{ width: "100%" }}>
            {loading ? "Signing in…" : "Sign in"}
          </button>
        </form>
        <div className="hint">
          <strong>Test logins</strong> (password for all: <code>password123</code>)
          <ul style={{ margin: "8px 0 0", paddingLeft: 18 }}>
            {TEST_LOGINS.map((t) => (
              <li key={t.email}>
                <code>{t.email}</code> — {t.role}
              </li>
            ))}
          </ul>
        </div>
      </div>
    </div>
  );
}
