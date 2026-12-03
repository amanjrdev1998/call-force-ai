export interface Role {
  name: string;
}

export interface User {
  id: number;
  name: string;
  email: string;
  roles?: Role[];
  permissions?: string[];
}

export interface LoginResponse {
  token: string;
  user: User;
}

export interface Paginator<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page?: number;
  total: number;
  from?: number | null;
  to?: number | null;
}

export interface Organization {
  id: number;
  name: string;
  email?: string | null;
  phone?: string | null;
  status: string;
  has_sms: boolean;
  has_call_transfer: boolean;
  has_caller_memory: boolean;
  wallet_balance: number | string;
  agents_count?: number;
  created_at?: string;
}

export interface Agent {
  id: number;
  name: string;
  phone_number?: string | null;
  voice?: string | null;
  languages?: string | string[] | null;
  direction?: string | null;
  call_type?: string | null;
  status: string;
  transfer_enabled?: boolean;
  organization_id?: number | null;
  organization?: { id: number; name: string } | null;
}

export interface Package {
  id: number;
  name: string;
  price: number | string;
  credits: number;
  status: string;
  description?: string | null;
}

export interface FinanceTransaction {
  id: number;
  organization?: { id: number; name: string } | null;
  agent?: { id: number; name: string } | null;
  duration_seconds?: number | null;
  cost: number | string;
  revenue: number | string;
  profit: number | string;
  called_at?: string | null;
}

export interface FinanceTotals {
  calls: number;
  revenue: number;
  cost: number;
  profit: number;
  margin_percent: number;
}

export interface FinanceTotalsResponse {
  totals: FinanceTotals;
  by_organization: Array<{
    organization_id: number;
    organization_name: string;
    calls: number;
    revenue: number;
    cost: number;
    profit: number;
    margin_percent: number;
  }>;
}

export interface Campaign {
  id: number;
  name: string;
  organization?: { id: number; name: string } | null;
  agent?: { id: number; name: string } | null;
  organization_id?: number | null;
  agent_id?: number | null;
  outbound_number?: string | null;
  status: string;
  concurrency_limit?: number | null;
  total_contacts: number;
  processed_contacts: number;
  pending_contacts: number;
}

export interface CampaignProgress {
  total: number;
  pending: number;
  dialing: number;
  in_progress: number;
  ended: number;
  declined: number;
  unanswered: number;
  failed: number;
  cancelled: number;
}

export interface CampaignContact {
  id: number;
  name?: string | null;
  phone?: string | null;
  status?: string | null;
  call_duration?: number | null;
  notes?: string | null;
}

export interface DashboardData {
  organizations: { active: number; inactive: number; total: number };
  agents: { active: number; total: number };
  calls_this_month: number;
  revenue_this_month: number;
  cost_this_month: number;
  profit_this_month: number;
  monthly: Array<{ month: string; revenue: number; cost: number; profit: number }>;
}

export interface AuditLog {
  id: number;
  user?: { name?: string; email?: string } | null;
  action?: string | null;
  description?: string | null;
  created_at?: string | null;
}
