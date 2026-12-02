export type UserRole = 'super_admin' | 'finance' | 'support';

export interface User {
  id: number;
  name: string;
  email: string;
  role: UserRole;
  is_active: boolean;
  last_login_at: string | null;
  created_at: string;
}

export interface PaginatedResponse<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

export interface Organization {
  id: number;
  name: string;
  slug: string;
  email: string;
  phone_number: string;
  status: 'active' | 'inactive';
  sms_enabled: boolean;
  call_transfer_enabled: boolean;
  caller_memory_enabled: boolean;
  wallet_balance: string | number;
  concurrency_limit: number;
  agents_count?: number;
  campaigns_count?: number;
  created_at: string;
  updated_at: string;
  agents?: Agent[];
}

export interface Agent {
  id: number;
  organization_id: number;
  organization?: Pick<Organization, 'id' | 'name' | 'slug' | 'status'>;
  name: string;
  phone_number: string;
  voice: string;
  supported_languages: string[];
  direction: 'inbound' | 'outbound';
  call_type: 'sip' | 'web';
  status: 'active' | 'inactive';
  call_transfer_enabled: boolean;
  transfer_phone_number: string | null;
  created_at: string;
}

export interface PackageItem {
  id: number;
  name: string;
  description: string | null;
  price: string | number;
  currency: string;
  credits: number;
  status: 'active' | 'inactive';
  payments_count?: number;
  created_at: string;
}

export interface Payment {
  id: number;
  organization_id: number;
  package_id: number;
  organization?: Pick<Organization, 'id' | 'name' | 'slug' | 'wallet_balance'>;
  package?: Pick<PackageItem, 'id' | 'name' | 'credits' | 'price'>;
  reference: string;
  gateway: 'razorpay' | 'stripe' | 'demo';
  gateway_order_id: string | null;
  gateway_payment_id: string | null;
  amount: string | number;
  currency: string;
  credits: number;
  status: 'pending' | 'paid' | 'failed' | 'refunded';
  metadata?: Record<string, unknown> | null;
  paid_at: string | null;
  created_at: string;
}

export interface WalletTransaction {
  id: number;
  organization_id: number;
  organization?: Pick<Organization, 'id' | 'name' | 'slug'>;
  payment?: Pick<Payment, 'id' | 'reference' | 'gateway'> | null;
  type: 'credit' | 'debit' | 'adjustment';
  amount: string | number;
  balance_before: string | number;
  balance_after: string | number;
  description: string;
  created_at: string;
}

export interface CallTransaction {
  id: number;
  organization_id: number;
  agent_id: number;
  organization?: Pick<Organization, 'id' | 'name' | 'slug'>;
  agent?: Pick<Agent, 'id' | 'name' | 'direction' | 'call_type'>;
  call_id: string;
  direction: 'inbound' | 'outbound';
  from_number: string;
  to_number: string;
  call_duration: number;
  cost: string | number;
  revenue: string | number;
  profit: string | number;
  status: 'answered' | 'declined' | 'unanswered' | 'failed';
  transaction_date: string;
}

export interface CampaignProgress {
  total: number;
  pending: number;
  dialing: number;
  in_progress: number;
  completed: number;
  declined: number;
  unanswered: number;
  failed: number;
  cancelled: number;
}

export interface Campaign {
  id: number;
  organization_id: number;
  agent_id: number;
  organization?: Pick<Organization, 'id' | 'name' | 'slug' | 'concurrency_limit'>;
  agent?: Pick<Agent, 'id' | 'name' | 'phone_number' | 'status'>;
  name: string;
  outbound_phone_number: string;
  status: 'draft' | 'running' | 'paused' | 'completed' | 'stopped';
  max_attempts: number;
  concurrency_limit: number;
  total_contacts: number;
  pending_count?: number;
  dialing_count?: number;
  in_progress_count?: number;
  completed_count?: number;
  completed_contacts_count?: number;
  declined_count?: number;
  unanswered_count?: number;
  failed_count?: number;
  cancelled_count?: number;
  started_at: string | null;
  paused_at: string | null;
  completed_at: string | null;
  stopped_at: string | null;
  created_at: string;
}

export interface CampaignContact {
  id: number;
  campaign_id: number;
  phone_number: string;
  name: string | null;
  context: string | null;
  custom_columns: Record<string, string> | null;
  status: 'pending' | 'dialing' | 'in_progress' | 'ended' | 'declined' | 'unanswered' | 'failed' | 'cancelled';
  attempt_count: number;
  call_duration: number;
  last_attempt_at: string | null;
  final_status: string | null;
  error_details: string | null;
}

export interface AuditLog {
  id: number;
  user_id: number | null;
  user?: Pick<User, 'id' | 'name' | 'email' | 'role'> | null;
  action: string;
  auditable_type: string | null;
  auditable_id: number | null;
  old_values: Record<string, unknown> | null;
  new_values: Record<string, unknown> | null;
  ip_address: string | null;
  created_at: string;
}

export interface SettingItem {
  id: number;
  key: string;
  value: unknown;
  group: string;
  description: string | null;
  updated_at: string;
}

export interface DashboardData {
  kpis: {
    total_organizations: number;
    active_organizations: number;
    inactive_organizations: number;
    active_ai_agents: number;
    total_calls_this_month: number;
    total_revenue: number | null;
    total_cost: number | null;
    total_profit: number | null;
  };
  monthly_revenue_vs_cost: Array<{
    month: string;
    revenue: number;
    cost: number;
    profit: number;
  }>;
  organization_growth: Array<{
    month: string;
    count: number;
  }>;
  recent_transactions: Payment[];
  recent_organizations: Organization[];
  recent_calls: CallTransaction[];
  campaign_activity: Campaign[];
}
