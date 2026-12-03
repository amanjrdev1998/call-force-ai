"use client";

import { useCallback, useEffect, useState } from "react";
import { apiDelete, apiGet, apiPost, apiPut, formatMoney, ApiError } from "@/lib/api";
import type { Organization, Package, Paginator } from "@/lib/types";

type PackageForm = { name: string; price: string; credits: string; status: string; description: string };
const EMPTY_FORM: PackageForm = { name: "", price: "", credits: "", status: "active", description: "" };

interface CheckoutResponse {
  checkout_url?: string | null;
  payment_id?: number | string | null;
}

export default function PackagesPage() {
  const [packages, setPackages] = useState<Package[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [showForm, setShowForm] = useState(false);
  const [editing, setEditing] = useState<Package | null>(null);
  const [form, setForm] = useState<PackageForm>(EMPTY_FORM);
  const [saving, setSaving] = useState(false);
  const [checkout, setCheckout] = useState<{ pkg: Package; paymentId: number | string } | null>(null);
  const [buyingId, setBuyingId] = useState<number | null>(null);
  // Buying credits is per-organization: the checkout API requires
  // organization_id, so the admin must pick which org the credits go to.
  const [organizations, setOrganizations] = useState<Organization[]>([]);
  const [orgId, setOrgId] = useState("");

  const load = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const [pkgData, orgData] = await Promise.all([
        apiGet<{ data: Package[] } | Package[]>("/packages"),
        apiGet<Paginator<Organization>>("/organizations?per_page=100&status=active"),
      ]);
      setPackages(Array.isArray(pkgData) ? pkgData : pkgData.data ?? []);
      setOrganizations(orgData.data ?? []);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Failed to load packages.");
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  function openCreate() {
    setEditing(null);
    setForm(EMPTY_FORM);
    setShowForm(true);
  }

  function openEdit(p: Package) {
    setEditing(p);
    setForm({
      name: p.name,
      price: String(p.price),
      credits: String(p.credits),
      status: p.status,
      description: p.description ?? "",
    });
    setShowForm(true);
  }

  async function save(e: React.FormEvent) {
    e.preventDefault();
    setSaving(true);
    setError("");
    try {
      const payload = {
        name: form.name,
        price: parseFloat(form.price) || 0,
        credits: parseInt(form.credits, 10) || 0,
        status: form.status,
        description: form.description || undefined,
      };
      if (editing) {
        await apiPut(`/packages/${editing.id}`, payload);
        setNotice("Package updated.");
      } else {
        await apiPost("/packages", payload);
        setNotice("Package created.");
      }
      setShowForm(false);
      load();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Save failed.");
    } finally {
      setSaving(false);
    }
  }

  async function buy(pkg: Package) {
    if (!orgId) {
      setError("Select an organization first — credits need an organization to go to.");
      return;
    }
    setBuyingId(pkg.id);
    setError("");
    setCheckout(null);
    try {
      const res = await apiPost<CheckoutResponse>(`/packages/${pkg.id}/checkout`, {
        organization_id: parseInt(orgId, 10),
      });
      if (res.checkout_url) {
        window.open(res.checkout_url, "_blank", "noopener,noreferrer");
      }
      if (res.payment_id !== undefined && res.payment_id !== null) {
        setCheckout({ pkg, paymentId: res.payment_id });
        setNotice("Checkout opened. Use the demo button below to simulate a successful payment (Stripe test mode).");
      } else if (!res.checkout_url) {
        setError("Checkout did not return a URL or payment id.");
      }
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Checkout failed.");
    } finally {
      setBuyingId(null);
    }
  }

  async function simulateSuccess() {
    if (!checkout) return;
    try {
      await apiPost(`/payments/${checkout.paymentId}/simulate-success`, {});
      setNotice(`Demo payment for "${checkout.pkg.name}" simulated as successful.`);
      setCheckout(null);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Simulate success failed.");
    }
  }

  return (
    <div>
      <h1>Packages</h1>
      {error && <div className="error">{error}</div>}
      {notice && <div className="success">{notice}</div>}

      <div className="toolbar">
        <button className="btn primary" onClick={openCreate}>+ New package</button>
        <label style={{ display: "flex", alignItems: "center", gap: 8, marginLeft: 12 }}>
          Buy for organization:
          <select value={orgId} onChange={(e) => setOrgId(e.target.value)}>
            <option value="">— Select organization —</option>
            {organizations.map((o) => (
              <option key={o.id} value={o.id}>
                {o.name} (wallet: ${Number(o.wallet_balance ?? 0).toFixed(2)})
              </option>
            ))}
          </select>
        </label>
      </div>
      {organizations.length === 0 && !loading && (
        <p className="muted">No active organizations found — create/activate one on the Organizations page before buying credits.</p>
      )}

      {checkout && (
        <div className="form-panel">
          <h2>Demo checkout — {checkout.pkg.name}</h2>
          <p className="muted">
            Payment ID: {checkout.paymentId} for{" "}
            {organizations.find((o) => String(o.id) === orgId)?.name ?? "the selected organization"}.
            The Stripe Checkout page opened in a new tab (test mode). For the demo, you can
            simulate a successful payment:
          </p>
          <div className="btn-row">
            <button className="btn primary" onClick={simulateSuccess}>Simulate success (demo)</button>
            <button className="btn" onClick={() => setCheckout(null)}>Dismiss</button>
          </div>
        </div>
      )}

      {showForm && (
        <form className="form-panel" onSubmit={save}>
          <h2>{editing ? "Edit package" : "New package"}</h2>
          <div className="form-grid">
            <div><label>Name</label><input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required /></div>
            <div><label>Price (USD)</label><input type="number" step="0.01" value={form.price} onChange={(e) => setForm({ ...form, price: e.target.value })} required /></div>
            <div><label>Credits</label><input type="number" value={form.credits} onChange={(e) => setForm({ ...form, credits: e.target.value })} required /></div>
            <div><label>Status</label>
              <select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })}>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
              </select>
            </div>
            <div className="full"><label>Description</label><textarea value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} rows={2} /></div>
          </div>
          <div className="btn-row" style={{ marginTop: 16 }}>
            <button className="btn primary" type="submit" disabled={saving}>{saving ? "Saving…" : "Save"}</button>
            <button className="btn" type="button" onClick={() => setShowForm(false)}>Cancel</button>
          </div>
        </form>
      )}

      {loading ? (
        <div className="center">Loading packages…</div>
      ) : packages.length === 0 ? (
        <div className="center">No packages yet.</div>
      ) : (
        <div className="grid" style={{ gridTemplateColumns: "repeat(auto-fill, minmax(260px, 1fr))" }}>
          {packages.map((p) => (
            <div className="card" key={p.id}>
              <h2 style={{ marginBottom: 4 }}>{p.name}</h2>
              <div style={{ fontSize: 24, fontWeight: 700 }}>{formatMoney(p.price)}</div>
              <p className="muted">{p.credits} credits</p>
              {p.description && <p>{p.description}</p>}
              <p><span className={`badge ${p.status === "active" ? "green" : "red"}`}>{p.status}</span></p>
              <div className="btn-row">
                <button className="btn primary small" disabled={buyingId === p.id} onClick={() => buy(p)}>
                  {buyingId === p.id ? "Opening…" : "Buy"}
                </button>
                <button className="btn small" onClick={() => openEdit(p)}>Edit</button>
                <button
                  className="btn small danger"
                  onClick={async () => {
                    if (!window.confirm(`Delete package ${p.name}?`)) return;
                    try {
                      await apiDelete(`/packages/${p.id}`);
                      setNotice("Package deleted.");
                      load();
                    } catch (err) {
                      setError(err instanceof ApiError ? err.message : "Delete failed.");
                    }
                  }}
                >
                  Delete
                </button>
              </div>
            </div>
          ))}
        </div>
      )}
    </div>
  );
}
