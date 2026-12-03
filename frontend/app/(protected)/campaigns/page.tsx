"use client";

import { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import { apiGet, apiPostForm, qs, ApiError } from "@/lib/api";
import type { Agent, Campaign, Organization, Paginator } from "@/lib/types";
import Pagination from "@/components/Pagination";

export default function CampaignsPage() {
  const [campaigns, setCampaigns] = useState<Paginator<Campaign> | null>(null);
  const [orgs, setOrgs] = useState<Organization[]>([]);
  const [agents, setAgents] = useState<Agent[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [organizationId, setOrganizationId] = useState("");
  const [status, setStatus] = useState("");
  const [page, setPage] = useState(1);
  const [showForm, setShowForm] = useState(false);
  const [saving, setSaving] = useState(false);

  // Create form state
  const [name, setName] = useState("");
  const [formOrgId, setFormOrgId] = useState("");
  const [formAgentId, setFormAgentId] = useState("");
  const [outboundNumber, setOutboundNumber] = useState("");
  const [concurrencyLimit, setConcurrencyLimit] = useState("1");
  const [file, setFile] = useState<File | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const data = await apiGet<Paginator<Campaign>>(
        "/campaigns" + qs({ organization_id: organizationId || undefined, status, page })
      );
      setCampaigns(data);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Failed to load campaigns.");
    } finally {
      setLoading(false);
    }
  }, [organizationId, status, page]);

  useEffect(() => {
    load();
  }, [load]);

  useEffect(() => {
    apiGet<Paginator<Organization>>("/organizations?per_page=100")
      .then((res) => setOrgs(res.data))
      .catch(() => setOrgs([]));
    apiGet<Paginator<Agent>>("/agents?per_page=100")
      .then((res) => setAgents(res.data))
      .catch(() => setAgents([]));
  }, []);

  async function create(e: React.FormEvent) {
    e.preventDefault();
    if (!file) {
      setError("Please choose a .csv file with contacts.");
      return;
    }
    setSaving(true);
    setError("");
    try {
      const fd = new FormData();
      fd.append("name", name);
      fd.append("organization_id", formOrgId);
      fd.append("agent_id", formAgentId);
      fd.append("outbound_number", outboundNumber);
      fd.append("concurrency_limit", concurrencyLimit);
      fd.append("file", file);
      await apiPostForm("/campaigns", fd);
      setNotice("Campaign created and queued.");
      setShowForm(false);
      setName("");
      setFormOrgId("");
      setFormAgentId("");
      setOutboundNumber("");
      setConcurrencyLimit("1");
      setFile(null);
      load();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Failed to create campaign.");
    } finally {
      setSaving(false);
    }
  }

  return (
    <div>
      <h1>Campaigns</h1>
      {error && <div className="error">{error}</div>}
      {notice && <div className="success">{notice}</div>}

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
          <label>Status</label>
          <select value={status} onChange={(e) => { setStatus(e.target.value); setPage(1); }}>
            <option value="">All</option>
            <option value="draft">Draft</option>
            <option value="active">Active</option>
            <option value="paused">Paused</option>
            <option value="completed">Completed</option>
            <option value="stopped">Stopped</option>
          </select>
        </div>
        <button className="btn primary" onClick={() => setShowForm((v) => !v)}>
          {showForm ? "Close form" : "+ New campaign"}
        </button>
      </div>

      {showForm && (
        <form className="form-panel" onSubmit={create}>
          <h2>New campaign</h2>
          <div className="form-grid">
            <div><label>Name</label><input value={name} onChange={(e) => setName(e.target.value)} required /></div>
            <div><label>Organization</label>
              <select value={formOrgId} onChange={(e) => setFormOrgId(e.target.value)} required>
                <option value="">Select organization</option>
                {orgs.map((o) => (
                  <option key={o.id} value={o.id}>{o.name}</option>
                ))}
              </select>
            </div>
            <div><label>Agent</label>
              <select value={formAgentId} onChange={(e) => setFormAgentId(e.target.value)} required>
                <option value="">Select agent</option>
                {agents.map((a) => (
                  <option key={a.id} value={a.id}>{a.name} — {a.organization?.name ?? ""}</option>
                ))}
              </select>
            </div>
            <div><label>Outbound number</label><input value={outboundNumber} onChange={(e) => setOutboundNumber(e.target.value)} required placeholder="+1…" /></div>
            <div><label>Concurrency limit</label><input type="number" min={1} value={concurrencyLimit} onChange={(e) => setConcurrencyLimit(e.target.value)} required /></div>
            <div><label>Contacts CSV (.csv)</label><input type="file" accept=".csv,text/csv" onChange={(e) => setFile(e.target.files?.[0] ?? null)} required /></div>
          </div>
          <p className="muted">CSV should contain one contact per row (name, phone). The backend queues the dialer.</p>
          <div className="btn-row">
            <button className="btn primary" type="submit" disabled={saving}>{saving ? "Uploading…" : "Create campaign"}</button>
            <button className="btn" type="button" onClick={() => setShowForm(false)}>Cancel</button>
          </div>
        </form>
      )}

      {loading ? (
        <div className="center">Loading campaigns…</div>
      ) : !campaigns || campaigns.data.length === 0 ? (
        <div className="center">No campaigns found.</div>
      ) : (
        <div className="table-wrap">
          <table>
            <thead>
              <tr><th>Name</th><th>Organization</th><th>Agent</th><th>Outbound #</th><th>Status</th><th>Concurrency</th><th>Total</th><th>Processed</th><th>Pending</th></tr>
            </thead>
            <tbody>
              {campaigns.data.map((c) => (
                <tr key={c.id}>
                  <td><Link href={`/campaigns/${c.id}`}>{c.name}</Link></td>
                  <td>{c.organization?.name ?? "—"}</td>
                  <td>{c.agent?.name ?? "—"}</td>
                  <td>{c.outbound_number ?? "—"}</td>
                  <td><span className="badge blue">{c.status}</span></td>
                  <td>{c.concurrency_limit ?? "—"}</td>
                  <td>{c.total_contacts}</td>
                  <td>{c.processed_contacts}</td>
                  <td>{c.pending_contacts}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {campaigns && (
        <Pagination currentPage={campaigns.current_page} lastPage={campaigns.last_page} total={campaigns.total} onPage={setPage} />
      )}
    </div>
  );
}
