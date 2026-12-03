"use client";

import { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import {
  apiDelete,
  apiGet,
  apiPost,
  apiPut,
  downloadBlob,
  formatMoney,
  qs,
  ApiError,
} from "@/lib/api";
import type { Organization, Paginator } from "@/lib/types";
import Pagination from "@/components/Pagination";

type OrgForm = {
  name: string;
  email: string;
  phone: string;
  status: string;
  has_sms: boolean;
  has_call_transfer: boolean;
  has_caller_memory: boolean;
  wallet_balance: string;
};

const EMPTY_FORM: OrgForm = {
  name: "",
  email: "",
  phone: "",
  status: "active",
  has_sms: false,
  has_call_transfer: false,
  has_caller_memory: false,
  wallet_balance: "0",
};

export default function OrganizationsPage() {
  const [orgs, setOrgs] = useState<Paginator<Organization> | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("");
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const [hasSms, setHasSms] = useState(false);
  const [hasTransfer, setHasTransfer] = useState(false);
  const [hasMemory, setHasMemory] = useState(false);
  const [page, setPage] = useState(1);
  const [selected, setSelected] = useState<number[]>([]);
  const [showForm, setShowForm] = useState(false);
  const [editing, setEditing] = useState<Organization | null>(null);
  const [form, setForm] = useState<OrgForm>(EMPTY_FORM);
  const [saving, setSaving] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const data = await apiGet<Paginator<Organization>>(
        "/organizations" +
          qs({
            search,
            status,
            from,
            to,
            has_sms: hasSms ? 1 : undefined,
            has_call_transfer: hasTransfer ? 1 : undefined,
            has_caller_memory: hasMemory ? 1 : undefined,
            page,
          })
      );
      setOrgs(data);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Failed to load organizations.");
    } finally {
      setLoading(false);
    }
  }, [search, status, from, to, hasSms, hasTransfer, hasMemory, page]);

  useEffect(() => {
    load();
  }, [load]);

  function applyFilters() {
    setPage(1);
    load();
  }

  function openCreate() {
    setEditing(null);
    setForm(EMPTY_FORM);
    setShowForm(true);
  }

  function openEdit(org: Organization) {
    setEditing(org);
    setForm({
      name: org.name,
      email: org.email ?? "",
      phone: org.phone ?? "",
      status: org.status,
      has_sms: !!org.has_sms,
      has_call_transfer: !!org.has_call_transfer,
      has_caller_memory: !!org.has_caller_memory,
      wallet_balance: String(org.wallet_balance ?? 0),
    });
    setShowForm(true);
  }

  async function save(e: React.FormEvent) {
    e.preventDefault();
    setSaving(true);
    setError("");
    try {
      const payload = { ...form, wallet_balance: parseFloat(form.wallet_balance) || 0 };
      if (editing) {
        await apiPut(`/organizations/${editing.id}`, payload);
        setNotice("Organization updated.");
      } else {
        await apiPost("/organizations", payload);
        setNotice("Organization created.");
      }
      setShowForm(false);
      load();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Save failed.");
    } finally {
      setSaving(false);
    }
  }

  async function toggleOrgStatus(org: Organization, next: "active" | "inactive") {
    try {
      await apiPost(`/organizations/${org.id}/${next === "active" ? "activate" : "deactivate"}`);
      setNotice(`Organization ${next === "active" ? "activated" : "deactivated"}.`);
      load();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Action failed.");
    }
  }

  async function bulk(action: "activate" | "deactivate" | "delete") {
    if (selected.length === 0) return;
    if (action === "delete" && !window.confirm(`Delete ${selected.length} organization(s)?`)) return;
    try {
      await apiPost("/organizations/bulk", { action, ids: selected });
      setNotice(`Bulk ${action} done.`);
      setSelected([]);
      load();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Bulk action failed.");
    }
  }

  async function exportCsv() {
    try {
      await downloadBlob("/organizations/export", "organizations.csv");
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Export failed.");
    }
  }

  const allIds = orgs?.data.map((o) => o.id) ?? [];
  const allSelected = allIds.length > 0 && allIds.every((id) => selected.includes(id));

  return (
    <div>
      <h1>Organizations</h1>
      {error && <div className="error">{error}</div>}
      {notice && <div className="success">{notice}</div>}

      <div className="toolbar">
        <div className="field">
          <label>Search</label>
          <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Name, email, phone…" />
        </div>
        <div className="field">
          <label>Status</label>
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">All</option>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
          </select>
        </div>
        <div className="field">
          <label>From</label>
          <input type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
        </div>
        <div className="field">
          <label>To</label>
          <input type="date" value={to} onChange={(e) => setTo(e.target.value)} />
        </div>
        <div className="field check">
          <label><input type="checkbox" checked={hasSms} onChange={(e) => setHasSms(e.target.checked)} /> SMS</label>
        </div>
        <div className="field check">
          <label><input type="checkbox" checked={hasTransfer} onChange={(e) => setHasTransfer(e.target.checked)} /> Call transfer</label>
        </div>
        <div className="field check">
          <label><input type="checkbox" checked={hasMemory} onChange={(e) => setHasMemory(e.target.checked)} /> Caller memory</label>
        </div>
        <button className="btn primary" onClick={applyFilters}>Apply filters</button>
        <button className="btn" onClick={exportCsv}>Export CSV</button>
        <button className="btn primary" onClick={openCreate}>+ New organization</button>
      </div>

      {showForm && (
        <form className="form-panel" onSubmit={save}>
          <h2>{editing ? "Edit organization" : "New organization"}</h2>
          <div className="form-grid">
            <div><label>Name</label><input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required /></div>
            <div><label>Email</label><input type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} /></div>
            <div><label>Phone</label><input value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} /></div>
            <div><label>Status</label>
              <select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })}>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
              </select>
            </div>
            <div><label>Wallet balance</label><input type="number" step="0.01" value={form.wallet_balance} onChange={(e) => setForm({ ...form, wallet_balance: e.target.value })} /></div>
          </div>
          <div className="check-row" style={{ marginTop: 14 }}>
            <label><input type="checkbox" checked={form.has_sms} onChange={(e) => setForm({ ...form, has_sms: e.target.checked })} /> SMS</label>
            <label><input type="checkbox" checked={form.has_call_transfer} onChange={(e) => setForm({ ...form, has_call_transfer: e.target.checked })} /> Call transfer</label>
            <label><input type="checkbox" checked={form.has_caller_memory} onChange={(e) => setForm({ ...form, has_caller_memory: e.target.checked })} /> Caller memory</label>
          </div>
          <div className="btn-row" style={{ marginTop: 16 }}>
            <button className="btn primary" type="submit" disabled={saving}>{saving ? "Saving…" : "Save"}</button>
            <button className="btn" type="button" onClick={() => setShowForm(false)}>Cancel</button>
          </div>
        </form>
      )}

      {selected.length > 0 && (
        <div className="btn-row" style={{ marginBottom: 12 }}>
          <span>{selected.length} selected</span>
          <button className="btn small" onClick={() => bulk("activate")}>Activate</button>
          <button className="btn small" onClick={() => bulk("deactivate")}>Deactivate</button>
          <button className="btn small danger" onClick={() => bulk("delete")}>Delete</button>
          <button className="btn small" onClick={() => setSelected([])}>Clear</button>
        </div>
      )}

      {loading ? (
        <div className="center">Loading organizations…</div>
      ) : !orgs || orgs.data.length === 0 ? (
        <div className="center">No organizations found.</div>
      ) : (
        <div className="table-wrap">
          <table>
            <thead>
              <tr>
                <th><input type="checkbox" checked={allSelected} onChange={(e) => setSelected(e.target.checked ? allIds : [])} /></th>
                <th>Name</th><th>Email</th><th>Phone</th><th>Status</th>
                <th>SMS</th><th>Transfer</th><th>Memory</th>
                <th>Wallet</th><th>Agents</th><th>Actions</th>
              </tr>
            </thead>
            <tbody>
              {orgs.data.map((org) => (
                <tr key={org.id}>
                  <td><input type="checkbox" checked={selected.includes(org.id)} onChange={(e) => setSelected(e.target.checked ? [...selected, org.id] : selected.filter((id) => id !== org.id))} /></td>
                  <td><Link href={`/organizations/${org.id}`}>{org.name}</Link></td>
                  <td>{org.email ?? "—"}</td>
                  <td>{org.phone ?? "—"}</td>
                  <td><span className={`badge ${org.status === "active" ? "green" : "red"}`}>{org.status}</span></td>
                  <td>{org.has_sms ? "Yes" : "No"}</td>
                  <td>{org.has_call_transfer ? "Yes" : "No"}</td>
                  <td>{org.has_caller_memory ? "Yes" : "No"}</td>
                  <td>{formatMoney(org.wallet_balance)}</td>
                  <td>{org.agents_count ?? "—"}</td>
                  <td>
                    <div className="btn-row">
                      <button className="btn small" onClick={() => openEdit(org)}>Edit</button>
                      {org.status === "active" ? (
                        <button className="btn small" onClick={() => toggleOrgStatus(org, "inactive")}>Deactivate</button>
                      ) : (
                        <button className="btn small" onClick={() => toggleOrgStatus(org, "active")}>Activate</button>
                      )}
                      <button
                        className="btn small danger"
                        onClick={async () => {
                          if (!window.confirm(`Delete ${org.name}?`)) return;
                          try {
                            await apiDelete(`/organizations/${org.id}`);
                            setNotice("Organization deleted.");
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
      {orgs && (
        <Pagination currentPage={orgs.current_page} lastPage={orgs.last_page} total={orgs.total} onPage={setPage} />
      )}
    </div>
  );
}
