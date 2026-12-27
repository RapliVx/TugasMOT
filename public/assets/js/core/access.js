import { appState } from './state.js';

export function canonicalRole(role = appState.user?.role) {
  return ['student', 'teacher', 'supervisor'].includes(role) ? role : '';
}

export const isStudent = (role) => canonicalRole(role) === 'student';
export const isTeacher = (role) => canonicalRole(role) === 'teacher';
export const isStaff = (role) => ['teacher', 'supervisor'].includes(canonicalRole(role));
export const isSupervisor = (role) => canonicalRole(role) === 'supervisor';
export const isCoordinator = (user = appState.user) => Boolean(user && Number(user.is_coordinator) === 1);
export const homeForRole = (role) => isStaff(role) ? '/admin/dashboard' : '/journal';
export const roleLabel = (role) => ({ teacher: 'Guru Pembimbing', supervisor: 'Pembimbing PKL', student: 'Siswa' }[canonicalRole(role)] || 'Akun');
export const roleIcon = (role) => ({ student: 'school', teacher: 'co_present', supervisor: 'verified_user' }[canonicalRole(role)] || 'badge');
export const roleWorkspaceLabel = (role) => ({
  student: 'Ruang Siswa PKL',
  teacher: 'Ruang Guru Pembimbing',
  supervisor: 'Ruang Pembimbing PKL',
}[canonicalRole(role)] || 'TugasMOT');
