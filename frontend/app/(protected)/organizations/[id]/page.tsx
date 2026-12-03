"use client";

import { useEffect, useState } from "react";
import Link from "next/link";
import { useParams } from "next/navigation";
import { apiGet, formatDate, formatMoney, ApiError } from "@/lib/api";
import type { Agent, FinanceTransaction, Organization, Paginator } from "@/lib/types";

interface OrgDetailResponse {
  organization: Organization;
  agents: Agent[];
  transactions: Paginator<FinanceTransaction>;
}

export default function OrganizationDetailPage() {
  const params = useParams();
  const id = String(params.id);
  const [data, setData] = useState<OrgDetailResponse | null>(null);
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    apiGet<OrgDetailResponse>(`/organizations/${id}`)
      .then(setData)
      .catch((err) =>
        setError(err instanceof ApiError ? err.message : "Failed to load organization.")
      )
      .finally(() => setLoading(false));
  }, [id]);

  if (loading) return <div className="center">Loading organization…</div>;
  if (error) return <div><h1>Organization</h1><div className="error">{error}</div></div>;
  if (!data) return <div className="center">Organization not found.</div>;

  const { organization: org, agents, transactions } = data;

  return (
    <div>
      <p><Link href="/organizations">← Back to organizations</Link></p>
      <h1>{org.name}</h1>
      <div className="card" style={{ marginBottom: 16 }}>
        <div className="detail-grid">
          <div className="item"><div className="k">Status</div><div className="v"><span className={`badge ${org.status === "active" ? "green" : "red"}`}>{org.status}</span></div></div>
          <div className="item"><div className="k">Email</div><div className="v">{org.email ?? "—"}</div></div>
          <div className="item"><div className="k">Phone</div><div className="v">{org.phone ?? "—"}</div></div>
          <div className="item"><div className="k">Wallet balance</div><div className="v">{formatMoney(org.wallet_balance)}</div></div>
          <div className="item"><div className="k">SMS</div><div className="v">{org.has_sms ? "Enabled" : "Disabled"}</div></div>
          <div className="item"><div className="k">Call transfer</div><div className="v">{org.has_call_transfer ? "Enabled" : "Disabled"}</div></div>
          <div className="item"><div className="k">Caller memory</div><div className="v">{org.has_caller_memory ? "Enabled" : "Disabled"}</div></div>
          <div className="item"><div className="k">Created</div><div className="v">{formatDate(org.created_at)}</div></div>
        </div>
      </div>

      <h2>Agents ({agents.length})</h2>
      {agents.length === 0 ? (
        <p className="muted">No agents for this organization.</p>
      ) : (
        <div className="table-wrap" style={{ marginBottom: 16 }}>
          <table>
            <thead><tr><th>Name</th><th>Phone</th><th>Voice</th><th>Direction</th><th>Call type</th><th>Status</th></tr></thead>
            <tbody>
              {agents.map((a) => (
                <tr key={a.id}>
                  <td>{a.name}</td>
                  <td>{a.phone_number ?? "—"}</td>
                  <td>{a.voice ?? "—"}</td>
                  <td>{a.direction ?? "—"}</td>
                  <td>{a.call_type ?? "—"}</td>
                  <td><span className={`badge ${a.status === "active" ? "green" : "red"}`}>{a.status}</span></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      <h2>Recent transactions</h2>
      {!transactions || transactions.data.length === 0 ? (
        <p className="muted">No transactions yet.</p>
      ) : (
        <div className="table-wrap">
          <table>
            <thead><tr><th>ID</th><th>Agent</th><th>Duration (s)</th><th>Cost</th><th>Revenue</th><th>Profit</th><th>Called at</th></tr></thead>
            <tbody>
              {transactions.data.map((t) => (
                <tr key={t.id}>
                  <td>{t.id}</td>
                  <td>{t.agent?.name ?? "—"}</td>
                  <td>{t.duration_seconds ?? "—"}</td>
                  <td>{formatMoney(t.cost)}</td>
                  <td>{formatMoney(t.revenue)}</td>
                  <td>{formatMoney(t.profit)}</td>
                  <td>{formatDate(t.called_at)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}
