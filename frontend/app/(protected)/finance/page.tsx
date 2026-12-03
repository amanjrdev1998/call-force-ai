"use client";

import { useCallback, useEffect, useState } from "react";
import { apiGet, downloadBlob, formatDate, formatMoney, qs, ApiError } from "@/lib/api";
import type { FinanceTotalsResponse, FinanceTransaction, Organization, Paginator } from "@/lib/types";
import Pagination from "@/components/Pagination";

export default function FinancePage() {
  const [txs, setTxs] = useState<Paginator<FinanceTransaction> | null>(null);
  const [totals, setTotals] = useState<FinanceTotalsResponse | null>(null);
  const [orgs, setOrgs] = useState<Organization[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [organizationId, setOrganizationId] = useState("");
  const [agentId, setAgentId] = useState("");
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const [profitFilter, setProfitFilter] = useState<"profit" | "loss" | "all">("all");
  const [page, setPage] = useState(1);

  const load = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const [txData, totalsData] = await Promise.all([
        apiGet<Paginator<FinanceTransaction>>(
          "/finance" +
            qs({ organization_id: organizationId || undefined, agent_id: agentId || undefined, from, to, page })
        ),
        apiGet<FinanceTotalsResponse>(
          "/finance/totals" +
            qs({ organization_id: organizationId || undefined, from, to, profit_filter: profitFilter })
        ),
      ]);
      setTxs(txData);
      setTotals(totalsData);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Failed to load finance data.");
    } finally {
      setLoading(false);
    }
  }, [organizationId, agentId, from, to, profitFilter, page]);

  useEffect(() => {
    load();
  }, [load]);

  useEffect(() => {
    apiGet<Paginator<Organization>>("/organizations?per_page=100")
      .then((res) => setOrgs(res.data))
      .catch(() => setOrgs([]));
  }, []);

  async function exportCsv() {
    try {
      await downloadBlob(
        "/finance/export" +
          qs({ organization_id: organizationId || undefined, agent_id: agentId || undefined, from, to }),
        "finance.csv"
      );
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Export failed.");
    }
  }

  const filtered = (txs?.data ?? []).filter((t) => {
    const profit = typeof t.profit === "string" ? parseFloat(t.profit) : t.profit;
    if (profitFilter === "profit") return profit > 0;
    if (profitFilter === "loss") return profit < 0;
    return true;
  });

  return (
    <div>
      <h1>Finance</h1>
      {error && <div className="error">{error}</div>}

      <div className="toolbar">
        <div className="field">
          <label>Organization</label>
          <select value={organizationId} onChange={(e) => { setOrganizationId(e.target.value); setPage(1); }}>
            <option value="">All organizations</option>
            {orgs.map((o) => (
              <option key={o.id} value={o.id}>{o.name}</option>
            ))}
          </select>
        </div>
        <div className="field">
          <label>Agent ID</label>
          <input value={agentId} onChange={(e) => setAgentId(e.target.value)} placeholder="e.g. 12" inputMode="numeric" />
        </div>
        <div className="field">
          <label>From</label>
          <input type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
        </div>
        <div className="field">
          <label>To</label>
          <input type="date" value={to} onChange={(e) => setTo(e.target.value)} />
        </div>
        <div className="field">
          <label>Profit / loss</label>
          <select value={profitFilter} onChange={(e) => setProfitFilter(e.target.value as "profit" | "loss" | "all")}>
            <option value="all">All</option>
            <option value="profit">Profit only</option>
            <option value="loss">Loss only</option>
          </select>
        </div>
        <button className="btn primary" onClick={() => { setPage(1); load(); }}>Apply filters</button>
        <button className="btn" onClick={exportCsv}>Export CSV</button>
      </div>

      {totals && (
        <div className="grid stats" style={{ marginBottom: 16 }}>
          <div className="card stat"><div className="label">Calls</div><div className="value">{totals.totals.calls}</div></div>
          <div className="card stat"><div className="label">Revenue</div><div className="value">{formatMoney(totals.totals.revenue)}</div></div>
          <div className="card stat"><div className="label">Cost</div><div className="value">{formatMoney(totals.totals.cost)}</div></div>
          <div className="card stat"><div className="label">Profit</div><div className="value">{formatMoney(totals.totals.profit)}</div></div>
          <div className="card stat"><div className="label">Margin</div><div className="value">{totals.totals.margin_percent}%</div></div>
        </div>
      )}

      {totals && totals.by_organization.length > 0 && (
        <div className="table-wrap" style={{ marginBottom: 16 }}>
          <table>
            <thead><tr><th>Organization</th><th>Calls</th><th>Revenue</th><th>Cost</th><th>Profit</th><th>Margin</th></tr></thead>
            <tbody>
              {totals.by_organization.map((row) => (
                <tr key={row.organization_id}>
                  <td>{row.organization_name}</td>
                  <td>{row.calls}</td>
                  <td>{formatMoney(row.revenue)}</td>
                  <td>{formatMoney(row.cost)}</td>
                  <td>{formatMoney(row.profit)}</td>
                  <td>{row.margin_percent}%</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {loading ? (
        <div className="center">Loading finance…</div>
      ) : !txs || txs.data.length === 0 ? (
        <div className="center">No transactions found.</div>
      ) : (
        <div className="table-wrap">
          <table>
            <thead><tr><th>ID</th><th>Organization</th><th>Agent</th><th>Duration (s)</th><th>Cost</th><th>Revenue</th><th>Profit</th><th>Called at</th></tr></thead>
            <tbody>
              {filtered.map((t) => (
                <tr key={t.id}>
                  <td>{t.id}</td>
                  <td>{t.organization?.name ?? "—"}</td>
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
      {txs && (
        <Pagination currentPage={txs.current_page} lastPage={txs.last_page} total={txs.total} onPage={setPage} />
      )}
    </div>
  );
}
