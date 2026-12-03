"use client";

import { useCallback, useEffect, useState } from "react";
import { apiDelete, apiGet, apiPost, apiPut, qs, ApiError } from "@/lib/api";
import type { Agent, Organization, Paginator } from "@/lib/types";
import Pagination from "@/components/Pagination";

type AgentForm = {
  name: string;
  phone_number: string;
  voice: string;
  languages: string;
  direction: string;
  call_type: string;
  status: string;
  transfer_enabled: boolean;
  organization_id: string;
};

const EMPTY_FORM: AgentForm = {
  name: "",
  phone_number: "",
  voice: "",
  languages: "",
  direction: "inbound",
  call_type: "web",
  status: "active",
  transfer_enabled: false,
  organization_id: "",
};

export default function AgentsPage() {
  const [agents, setAgents] = useState<Paginator<Agent> | null>(null);
  const [orgs, setOrgs] = useState<Organization[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [organizationId, setOrganizationId] = useState("");
  const [status, setStatus] = useState("");
  const [direction, setDirection] = useState("");
  const [callType, setCallType] = useState("");
  const [page, setPage] = useState(1);
  const [showForm, setShowForm] = useState(false);
  const [editing, setEditing] = useState<Agent | null>(null);
  const [form, setForm] = useState<AgentForm>(EMPTY_FORM);
  const [saving, setSaving] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const data = await apiGet<Paginator<Agent>>(
        "/agents" +
          qs({
            organization_id: organizationId || undefined,
            status,
            direction,
            call_type: callType,
            page,
          })
      );
      setAgents(data);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Failed to load agents.");
    } finally {
      setLoading(false);
    }
  }, [organizationId, status, direction, callType, page]);

  useEffect(() => {
    load();
  }, [load]);

  useEffect(() => {
    apiGet<Paginator<Organization>>("/organizations?per_page=100")
      .then((res) => setOrgs(res.data))
      .catch(() => setOrgs([]));
  }, []);

  function openCreate() {
    setEditing(null);
    setForm(EMPTY_FORM);
    setShowForm(true);
  }

  function openEdit(a: Agent) {
    setEditing(a);
    setForm({
      name: a.name,
      phone_number: a.phone_number ?? "",
      voice: a.voice ?? "",
      languages: Array.isArray(a.languages) ? a.languages.join(", ") : a.languages ?? "",
      direction: a.direction ?? "inbound",
      call_type: a.call_type ?? "web",
      status: a.status,
      transfer_enabled: !!a.transfer_enabled,
      organization_id: a.organization_id ? String(a.organization_id) : "",
    });
    setShowForm(true);
  }

  async function save(e: React.FormEvent) {
    e.preventDefault();
    setSaving(true);
    setError("");
    try {
      const payload = {
        ...form,
        organization_id: form.organization_id ? Number(form.organization_id) : null,
        languages: form.languages
          .split(",")
          .map((s) => s.trim())
          .filter(Boolean),
      };
      if (editing) {
        await apiPut(`/agents/${editing.id}`, payload);
        setNotice("Agent updated.");
      } else {
        await apiPost("/agents", payload);
        setNotice("Agent created.");
      }
      setShowForm(false);
      load();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Save failed.");
    } finally {
      setSaving(false);
    }
  }

  return (
    <div>
      <h1>Agents</h1>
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
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
          </select>
        </div>
        <div className="field">
          <label>Direction</label>
          <select value={direction} onChange={(e) => { setDirection(e.target.value); setPage(1); }}>
            <option value="">All</option>
            <option value="inbound">Inbound</option>
            <option value="outbound">Outbound</option>
          </select>
        </div>
        <div className="field">
          <label>Call type</label>
          <select value={callType} onChange={(e) => { setCallType(e.target.value); setPage(1); }}>
            <option value="">All</option>
            <option value="sip">SIP</option>
            <option value="web">Web</option>
          </select>
        </div>
        <button className="btn primary" onClick={openCreate}>+ New agent</button>
      </div>

      {showForm && (
        <form className="form-panel" onSubmit={save}>
          <h2>{editing ? "Edit agent" : "New agent"}</h2>
          <div className="form-grid">
            <div><label>Name</label><input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required /></div>
            <div><label>Phone number</label><input value={form.phone_number} onChange={(e) => setForm({ ...form, phone_number: e.target.value })} /></div>
            <div><label>Voice</label><input value={form.voice} onChange={(e) => setForm({ ...form, voice: e.target.value })} placeholder="e.g. en-US-Neural" /></div>
            <div><label>Languages (comma separated)</label><input value={form.languages} onChange={(e) => setForm({ ...form, languages: e.target.value })} placeholder="en, hi" /></div>
            <div><label>Direction</label>
              <select value={form.direction} onChange={(e) => setForm({ ...form, direction: e.target.value })}>
                <option value="inbound">Inbound</option>
                <option value="outbound">Outbound</option>
              </select>
            </div>
            <div><label>Call type</label>
              <select value={form.call_type} onChange={(e) => setForm({ ...form, call_type: e.target.value })}>
                <option value="sip">SIP</option>
                <option value="web">Web</option>
              </select>
            </div>
            <div><label>Status</label>
              <select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })}>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
              </select>
            </div>
            <div><label>Organization</label>
              <select value={form.organization_id} onChange={(e) => setForm({ ...form, organization_id: e.target.value })}>
                <option value="">— None —</option>
                {orgs.map((o) => (
                  <option key={o.id} value={o.id}>{o.name}</option>
                ))}
              </select>
            </div>
          </div>
          <div className="check-row" style={{ marginTop: 14 }}>
            <label><input type="checkbox" checked={form.transfer_enabled} onChange={(e) => setForm({ ...form, transfer_enabled: e.target.checked })} /> Transfer enabled</label>
          </div>
          <div className="btn-row" style={{ marginTop: 16 }}>
            <button className="btn primary" type="submit" disabled={saving}>{saving ? "Saving…" : "Save"}</button>
            <button className="btn" type="button" onClick={() => setShowForm(false)}>Cancel</button>
          </div>
        </form>
      )}

      {loading ? (
        <div className="center">Loading agents…</div>
      ) : !agents || agents.data.length === 0 ? (
        <div className="center">No agents found.</div>
      ) : (
        <div className="table-wrap">
          <table>
            <thead>
              <tr><th>Name</th><th>Phone</th><th>Voice</th><th>Languages</th><th>Direction</th><th>Call type</th><th>Status</th><th>Transfer</th><th>Organization</th><th>Actions</th></tr>
            </thead>
            <tbody>
              {agents.data.map((a) => (
                <tr key={a.id}>
                  <td>{a.name}</td>
                  <td>{a.phone_number ?? "—"}</td>
                  <td>{a.voice ?? "—"}</td>
                  <td>{Array.isArray(a.languages) ? a.languages.join(", ") : a.languages ?? "—"}</td>
                  <td>{a.direction ?? "—"}</td>
                  <td>{a.call_type ?? "—"}</td>
                  <td><span className={`badge ${a.status === "active" ? "green" : "red"}`}>{a.status}</span></td>
                  <td>{a.transfer_enabled ? "Yes" : "No"}</td>
                  <td>{a.organization?.name ?? "—"}</td>
                  <td>
                    <div className="btn-row">
                      <button className="btn small" onClick={() => openEdit(a)}>Edit</button>
                      <button
                        className="btn small danger"
                        onClick={async () => {
                          if (!window.confirm(`Delete agent ${a.name}?`)) return;
                          try {
                            await apiDelete(`/agents/${a.id}`);
                            setNotice("Agent deleted.");
                            load();
                          } catch (err) {
                            setError(err instanceof ApiError ? err.message : "Delete failed.");
                          }
                        }}
                      >
                        Delete
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {agents && (
        <Pagination currentPage={agents.current_page} lastPage={agents.last_page} total={agents.total} onPage={setPage} />
      )}
    </div>
  );
}
