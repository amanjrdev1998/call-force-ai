"use client";

import { useCallback, useEffect, useState } from "react";
import { apiGet, formatDate, qs, ApiError } from "@/lib/api";
import type { AuditLog, Paginator } from "@/lib/types";
import Pagination from "@/components/Pagination";

export default function AuditLogsPage() {
  const [logs, setLogs] = useState<Paginator<AuditLog> | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [page, setPage] = useState(1);

  const load = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const data = await apiGet<Paginator<AuditLog>>("/audit-logs" + qs({ page }));
      setLogs(data);
    } catch (err) {
      // Audit logs are optional — fail gracefully instead of breaking the page.
      setError(
        err instanceof ApiError
          ? `Audit logs unavailable: ${err.message}`
          : "Audit logs unavailable."
      );
      setLogs(null);
    } finally {
      setLoading(false);
    }
  }, [page]);

  useEffect(() => {
    load();
  }, [load]);

  return (
    <div>
      <h1>Audit Logs</h1>
      {error && <div className="error">{error}</div>}
      {loading ? (
        <div className="center">Loading audit logs…</div>
      ) : !logs || logs.data.length === 0 ? (
        <div className="center">No audit log entries.</div>
      ) : (
        <div className="table-wrap">
          <table>
            <thead><tr><th>ID</th><th>User</th><th>Action</th><th>Description</th><th>When</th></tr></thead>
            <tbody>
              {logs.data.map((l) => (
                <tr key={l.id}>
                  <td>{l.id}</td>
                  <td>{l.user?.name ?? l.user?.email ?? "—"}</td>
                  <td>{l.action ?? "—"}</td>
                  <td className="wrap">{l.description ?? "—"}</td>
                  <td>{formatDate(l.created_at)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {logs && (
        <Pagination currentPage={logs.current_page} lastPage={logs.last_page} total={logs.total} onPage={setPage} />
      )}
    </div>
  );
}
