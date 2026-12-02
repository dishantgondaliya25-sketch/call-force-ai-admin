import React from 'react';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { AuthProvider, useAuth } from './contexts/AuthContext';
import { ToastProvider } from './contexts/ToastContext';
import { AdminLayout } from './components/layout/AdminLayout';
import { LoginPage } from './pages/LoginPage';
import { DashboardPage } from './pages/DashboardPage';
import { OrganizationsPage } from './pages/OrganizationsPage';
import { OrganizationDetailPage } from './pages/OrganizationDetailPage';
import { AgentsPage } from './pages/AgentsPage';
import { PackagesPage } from './pages/PackagesPage';
import { PaymentsPage } from './pages/PaymentsPage';
import { FinancePage } from './pages/FinancePage';
import { CampaignsPage } from './pages/CampaignsPage';
import { CampaignDetailPage } from './pages/CampaignDetailPage';
import { AdminUsersPage } from './pages/AdminUsersPage';
import { AuditLogsPage } from './pages/AuditLogsPage';
import { SettingsPage } from './pages/SettingsPage';
import { UserRole } from './types';

function ProtectedRoute({
  children,
  roles,
}: {
  children: React.ReactNode;
  roles?: UserRole[];
}) {
  const { user, loading, hasRole } = useAuth();

  if (loading) {
    return (
      <div className="min-h-screen flex items-center justify-center bg-slate-50 text-sm text-slate-500">
        Loading Call Force AI...
      </div>
    );
  }

  if (!user) {
    return <Navigate to="/login" replace />;
  }

  if (roles && !hasRole(...roles)) {
    return (
      <AdminLayout>
        <div className="bg-white rounded-2xl border border-rose-200 p-8 text-center max-w-lg mx-auto mt-10">
          <h2 className="text-lg font-bold text-slate-900">403 — Access Restricted</h2>
          <p className="text-sm text-slate-600 mt-1">
            Your role ({user.role.replace('_', ' ')}) does not have permission to view this section.
          </p>
        </div>
      </AdminLayout>
    );
  }

  return <AdminLayout>{children}</AdminLayout>;
}

export default function App() {
  return (
    <ToastProvider>
      <AuthProvider>
        <BrowserRouter>
          <Routes>
            <Route path="/login" element={<LoginPage />} />
            <Route path="/" element={<Navigate to="/dashboard" replace />} />
            <Route path="/dashboard" element={<ProtectedRoute><DashboardPage /></ProtectedRoute>} />
            <Route path="/organizations" element={<ProtectedRoute roles={['super_admin', 'support']}><OrganizationsPage /></ProtectedRoute>} />
            <Route path="/organizations/:id" element={<ProtectedRoute roles={['super_admin', 'support']}><OrganizationDetailPage /></ProtectedRoute>} />
            <Route path="/agents" element={<ProtectedRoute roles={['super_admin', 'support']}><AgentsPage /></ProtectedRoute>} />
            <Route path="/packages" element={<ProtectedRoute roles={['super_admin', 'finance']}><PackagesPage /></ProtectedRoute>} />
            <Route path="/payments" element={<ProtectedRoute roles={['super_admin', 'finance']}><PaymentsPage /></ProtectedRoute>} />
            <Route path="/finance" element={<ProtectedRoute roles={['super_admin', 'finance']}><FinancePage /></ProtectedRoute>} />
            <Route path="/campaigns" element={<ProtectedRoute roles={['super_admin', 'support']}><CampaignsPage /></ProtectedRoute>} />
            <Route path="/campaigns/:id" element={<ProtectedRoute roles={['super_admin', 'support']}><CampaignDetailPage /></ProtectedRoute>} />
            <Route path="/admin-users" element={<ProtectedRoute roles={['super_admin']}><AdminUsersPage /></ProtectedRoute>} />
            <Route path="/audit-logs" element={<ProtectedRoute roles={['super_admin']}><AuditLogsPage /></ProtectedRoute>} />
            <Route path="/settings" element={<ProtectedRoute roles={['super_admin']}><SettingsPage /></ProtectedRoute>} />
            <Route path="*" element={<Navigate to="/dashboard" replace />} />
          </Routes>
        </BrowserRouter>
      </AuthProvider>
    </ToastProvider>
  );
}
