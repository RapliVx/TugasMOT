import { appState } from './state.js';

export function canonicalRole(role = appState.user?.role) {
  return role === 'admin' ? 'supervisor' : role === 'user' ? 'student' : role;
}

export const isStudent = (role) => canonicalRole(role) === 'student';
export const isStaff = (role) => ['teacher', 'supervisor'].includes(canonicalRole(role));
export const isSupervisor = (role) => canonicalRole(role) === 'supervisor';
export const isCoordinator = (user = appState.user) => Boolean(user && (Number(user.is_coordinator) === 1 || user.role === 'admin'));
export const homeForRole = (role) => isStaff(role) ? '/admin/dashboard' : '/journal';
export const roleLabel = (role) => ({ teacher: 'Guru pembimbing', supervisor: 'Pembimbing PKL', student: 'Siswa' }[canonicalRole(role)] || 'Akun');
