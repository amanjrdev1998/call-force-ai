"use client";

import { useEffect, useState } from "react";
import { apiGet, formatMoney, ApiError } from "@/lib/api";
import type { DashboardData } from "@/lib/types";

function BarChart({ monthly }: { monthly: DashboardData["monthly"] }) {
  if (!monthly || monthly.length === 0) {
    return <p className="muted">No monthly data yet.</p>;
  }
  const max = Math.max(1, ...monthly.flatMap((m) => [m.revenue, m.cost]));
  const W = 720;
  const H = 260;
  const pad = 36;
  const chartW = W - pad * 2;
  const chartH = H - pad - 24;
  const groupW = chartW / monthly.length;
  const barW = Math.min(28, (groupW - 12) / 2);
  return (
    <svg viewBox={`0 0 ${W} ${H}`} className="chart" role="img" aria-label="Monthly revenue vs cost">
      {[0.25, 0.5, 0.75, 1].map((f) => {
        const y = pad + chartH * (1 - f);
        return (
          <g key={f}>
            <line x1={pad} x2={W - pad} y1={y} y2={y} stroke="#e2e8f0" />
            <text x={pad - 6} y={y + 4} textAnchor="end" fontSize="11" fill="#6b7686">
              {formatMoney(max * f)}
            </text>
          </g>
        );
      })}
      {monthly.map((m, i) => {
        const gx = pad + i * groupW + (groupW - barW * 2 - 6) / 2;
        const revH = (m.revenue / max) * chartH;
        const costH = (m.cost / max) * chartH;
        return (
          <g key={m.month}>
            <rect x={gx} y={pad + chartH - revH} width={barW} height={revH} fill="#1d4ed8" rx={2}>
              <title>{`${m.month} revenue ${formatMoney(m.revenue)}`}</title>
            </rect>
            <rect x={gx + barW + 6} y={pad + chartH - costH} width={barW} height={costH} fill="#f59e0b" rx={2}>
              <title>{`${m.month} cost ${formatMoney(m.cost)}`}</title>
            </rect>
            <text x={pad + i * groupW + groupW / 2} y={H - 6} textAnchor="middle" fontSize="11" fill="#6b7686">
              {m.month}
            </text>
          </g>
        );
      })}
      <g fontSize="12" fill="#1a2233">
        <rect x={pad} y={4} width={12} height={12} fill="#1d4ed8" />
        <text x={pad + 16} y={14}>Revenue</text>
        <rect x={pad + 100} y={4} width={12} height={12} fill="#f59e0b" />
        <text x={pad + 116} y={14}>Cost</text>
      </g>
    </svg>
  );
}

export default function DashboardPage() {
  const [data, setData] = useState<DashboardData | null>(null);
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    apiGet<DashboardData>("/dashboard")
      .then(setData)
      .catch((err) =>
        setError(err instanceof ApiError ? err.message : "Failed to load dashboard.")
      )
      .finally(() => setLoading(false));
  }, []);

  if (loading) return <div className="center">Loading dashboard…</div>;
  if (error) return <div><h1>Dashboard</h1><div className="error">{error}</div></div>;
  if (!data) return <div className="center">No dashboard data.</div>;

  return (
    <div>
      <h1>Dashboard</h1>
      <div className="grid stats" style={{ marginBottom: 16 }}>
        <div className="card stat">
          <div className="label">Organizations</div>
          <div className="value">{data.organizations.total}</div>
          <div className="sub">{data.organizations.active} active · {data.organizations.inactive} inactive</div>
        </div>
        <div className="card stat">
          <div className="label">Agents</div>
          <div className="value">{data.agents.total}</div>
          <div className="sub">{data.agents.active} active</div>
        </div>
        <div className="card stat">
          <div className="label">Calls this month</div>
          <div className="value">{data.calls_this_month}</div>
        </div>
        <div className="card stat">
          <div className="label">Revenue this month</div>
          <div className="value">{formatMoney(data.revenue_this_month)}</div>
        </div>
        <div className="card stat">
          <div className="label">Cost this month</div>
          <div className="value">{formatMoney(data.cost_this_month)}</div>
        </div>
        <div className="card stat">
          <div className="label">Profit this month</div>
          <div className="value">{formatMoney(data.profit_this_month)}</div>
        </div>
      </div>
      <div className="card">
        <h2>Monthly revenue vs cost</h2>
        <BarChart monthly={data.monthly} />
      </div>
    </div>
  );
}
