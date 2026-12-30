// Satu aturan warna badge untuk seluruh aplikasi.
export function nada(status: string): 'good' | 'warn' | 'bad' | 'off' | '' {
    if (['approved', 'confirmed', 'active', 'paid', 'waived', 'verified'].includes(status)) return 'good';
    if (['pending', 'deactivation', 'pending_verification', 'partial'].includes(status)) return 'warn';
    if (['rejected', 'overdue', 'suspended'].includes(status)) return 'bad';
    if (status === 'inactive') return 'off';
    return '';
}
