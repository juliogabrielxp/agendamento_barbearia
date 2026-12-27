import { Calendar, CalendarCheck, CalendarPlus, Settings, Sparkles, User } from 'lucide-react';

export const MENU_DA_CLIENTE = [
    { id: 'agendar', label: 'Agendar', Icon: CalendarPlus },
    { id: 'meus-agendamentos', label: 'Meus horários', Icon: CalendarCheck },
    { id: 'perfil', label: 'Perfil', Icon: User },
];

// Só o que se usa todo dia. Folgas e Profissionais abrem por Config: quase toda dona trabalha sozinha
export const MENU_DO_PAINEL = [
    { id: 'agenda', label: 'Agenda', Icon: Calendar },
    { id: 'servicos', label: 'Serviços', Icon: Sparkles },
    { id: 'configuracoes', label: 'Config', Icon: Settings },
];
