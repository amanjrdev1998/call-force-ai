"use client";

import { useEffect, useState } from "react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { clearAuth, getStoredUser, getToken } from "@/lib/api";
import type { User } from "@/lib/types";

const NAV = [
  { href: "/dashboard", label: "Dashboard" },
  { href: "/organizations", label: "Organizations" },
  { href: "/agents", label: "Agents" },
  { href: "/packages", label: "Packages" },
  { href: "/finance", label: "Finance" },
  { href: "/campaigns", label: "Campaigns" },
  { href: "/audit-logs", label: "Audit Logs" },
];

export default function ProtectedLayout({ children }: { children: React.ReactNode }) {
  const router = useRouter();
  const pathname = usePathname();
  const [user, setUser] = useState<User | null>(null);
  const [checked, setChecked] = useState(false);

  useEffect(() => {
    if (!getToken()) {
      router.replace("/login");
      return;
    }
    setUser(getStoredUser());
    setChecked(true);
  }, [router]);

  function logout() {
    clearAuth();
    router.push("/login");
  }

  if (!checked) return <div className="center">Loading…</div>;

  return (
    <div className="shell">
      <aside className="sidebar">
        <div className="brand">Call Force AI</div>
        <nav>
          {NAV.map((item) => (
            <Link
              key={item.href}
              href={item.href}
              className={
                pathname === item.href || pathname.startsWith(item.href + "/")
                  ? "active"
                  : ""
              }
            >
              {item.label}
            </Link>
          ))}
        </nav>
      </aside>
      <div className="main">
        <header className="topbar">
          <span className="muted">Super-admin panel</span>
          <span>
            <span className="user">{user?.email ?? ""}</span>
            <button className="btn small" onClick={logout}>
              Logout
            </button>
          </span>
        </header>
        <main className="content">{children}</main>
      </div>
    </div>
  );
}
