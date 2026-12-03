"use client";

import { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import { useParams } from "next/navigation";
import { apiGet, apiPost, downloadBlob, ApiError } from "@/lib/api";
import type { Campaign, CampaignContact, CampaignProgress, Paginator } from "@/lib/types";

interface CampaignDetailResponse {
  campaign: Campaign;
  progress: CampaignProgress;
  contacts: Paginator<CampaignContact>;
}

const PROGRESS_KEYS: Array<{ key: keyof CampaignProgress; label: string }> = [
  { key: "total", label: "Total" },
  { key: "pending", label: "Pending" },
  { key: "dialing", label: "Dialing" },
  { key: "in_progress", label: "In progress" },
  { key: "ended", label: "Ended" },
  { key: "declined", label: "Declined" },
  { key: "unanswered", label: "Unanswered" },
  { key: "failed", label: "Failed" },
  { key: "cancelled", label: "Cancelled" },
];

export default function CampaignDetailPage() {
  const params = useParams();
  const id = String(params.id);
  const [data, setData] = useState<CampaignDetailResponse | null>(null);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [loading, setLoading] = useState(true);
  const [acting, setActing] = useState(false);

  const load = useCallback(async () => {
    try {
      const res = await apiGet<CampaignDetailResponse>(`/campaigns/${id}`);
      setData(res);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Failed to load campaign.");
    } finally {
      setLoading(false);
    }
  }, [id]);

  useEffect(() => {
    load();
    const t = setInterval(load, 5000);
    return () => clearInterval(t);
  }, [load]);

  async function action(verb: "pause" | "resume" | "stop") {
    if (verb === "stop" && !window.confirm("Stop this campaign? It cannot be resumed.")) return;
    setActing(true);
    setError("");
    try {
      await apiPost(`/campaigns/${id}/${verb}`, {});
      setNotice(`Campaign ${verb === "stop" ? "stopped" : verb === "pause" ? "paused" : "resumed"}.`);
      load();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : `Failed to ${verb} campaign.`);
    } finally {
      setActing(false);
    }
  }

  async function downloadReport() {
    try {
      await downloadBlob(`/campaigns/${id}/report`, `campaign-${id}-report.csv`);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Report download failed.");
    }
  }

  if (loading) return <div className="center">Loading campaign…</div>;
  if (error && !data) return <div><h1>Campaign</h1><div className="error">{error}</div></div>;
  if (!data) return <div className="center">Campaign not found.</div>;

  const { campaign, progress, contacts } = data;
  const done = progress.total > 0 ? Math.round(((progress.total - progress.pending) / progress.total) * 100) : 0;

  return (
    <div>
      <p><Link href="/campaigns">← Back to campaigns</Link></p>
      <h1>{campaign.name}</h1>
      {error && <div className="error">{error}</div>}
      {notice && <div className="success">{notice}</div>}

      <div className="card" style={{ marginBottom: 16 }}>
        <div className="detail-grid">
          <div className="item"><div className="k">Status</div><div className="v"><span className="badge blue">{campaign.status}</span></div></div>
          <div className="item"><div className="k">Organization</div><div className="v">{campaign.organization?.name ?? "—"}</div></div>
          <div className="item"><div className="k">Agent</div><div className="v">{campaign.agent?.name ?? "—"}</div></div>
          <div className="item"><div className="k">Outbound number</div><div className="v">{campaign.outbound_number ?? "—"}</div></div>
          <div className="item"><div className="k">Concurrency limit</div><div className="v">{campaign.concurrency_limit ?? "—"}</div></div>
          <div className="item"><div className="k">Progress</div><div className="v">{done}% ({progress.total - progress.pending} of {progress.total})</div></div>
        </div>
        <div className="btn-row" style={{ marginTop: 16 }}>
          <button className="btn" disabled={acting} onClick={() => action("pause")}>Pause</button>
          <button className="btn" disabled={acting} onClick={() => action("resume")}>Resume</button>
          <button className="btn danger" disabled={acting} onClick={() => action("stop")}>Stop</button>
          <button className="btn" onClick={downloadReport}>Download report (CSV)</button>
          <span className="muted">Live — refreshes every 5s</span>
        </div>
      </div>

      <h2>Progress</h2>
      <div className="grid stats" style={{ marginBottom: 16 }}>
        {PROGRESS_KEYS.map(({ key, label }) => (
          <div className="card stat" key={key}>
            <div className="label">{label}</div>
            <div className="value">{progress[key] ?? 0}</div>
          </div>
        ))}
      </div>

      <h2>Contacts ({contacts?.total ?? contacts?.data?.length ?? 0})</h2>
      {!contacts || contacts.data.length === 0 ? (
        <p className="muted">No contacts yet.</p>
      ) : (
        <div className="table-wrap">
          <table>
            <thead><tr><th>ID</th><th>Name</th><th>Phone</th><th>Status</th><th>Duration (s)</th><th>Notes</th></tr></thead>
            <tbody>
              {contacts.data.map((c) => (
                <tr key={c.id}>
                  <td>{c.id}</td>
                  <td>{c.name ?? "—"}</td>
                  <td>{c.phone ?? "—"}</td>
                  <td>{c.status ? <span className="badge">{c.status}</span> : "—"}</td>
                  <td>{c.call_duration ?? "—"}</td>
                  <td className="wrap">{c.notes ?? "—"}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}
