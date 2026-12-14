import { create } from 'zustand';

/** The company this phone works for, from GET /tenants/resolve. */
export interface CurrentTenant {
  code: string;
  name: string;
  apiBaseUrl: string;
  /** The company's one small logo (from GET /brand), shown in the header and on receipts. */
  logoUrl: string | null;
}

interface TenantState {
  tenant: CurrentTenant | null;
  setTenant: (tenant: CurrentTenant) => void;
  clearTenant: () => void;
}

/**
 * Small UI state only (MOBILE-APP.md section 2). The durable copy of the tenant
 * lives in SQLite (src/db); this store mirrors it for the screens.
 */
export const useTenantStore = create<TenantState>()((set) => ({
  tenant: null,
  setTenant: (tenant) => set({ tenant }),
  clearTenant: () => set({ tenant: null }),
}));
