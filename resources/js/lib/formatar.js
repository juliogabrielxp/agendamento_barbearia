export function formatarPreco(valor) {
    return Number(valor).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

// Serviço cujo valor depende de avaliação (ex.: cabelo longo) mostra o preço mínimo
export function formatarPrecoDoServico(servico) {
    const preco = formatarPreco(servico.preco);
    return servico.preco_a_partir_de ? `a partir de ${preco}` : preco;
}

// Dias no padrão ISO-8601, como a API manda: 1 = segunda ... 7 = domingo
export const DIAS_DA_SEMANA = [
    { valor: 1, curto: 'Seg', longo: 'segunda' },
    { valor: 2, curto: 'Ter', longo: 'terça' },
    { valor: 3, curto: 'Qua', longo: 'quarta' },
    { valor: 4, curto: 'Qui', longo: 'quinta' },
    { valor: 5, curto: 'Sex', longo: 'sexta' },
    { valor: 6, curto: 'Sáb', longo: 'sábado' },
    { valor: 7, curto: 'Dom', longo: 'domingo' },
];

// Date.getDay() conta domingo como 0; a API usa 7
export function diaDaSemanaIso(data) {
    return data.getDay() === 0 ? 7 : data.getDay();
}

// [1..6] -> "De segunda a sábado"; [1, 3, 5] -> "Segunda, quarta e sexta"
export function descreverDiasDeFuncionamento(dias = []) {
    const ordenados = [...dias].sort((a, b) => a - b);
    if (ordenados.length === 7) return 'Todos os dias';

    const nomes = ordenados.map(dia => DIAS_DA_SEMANA[dia - 1].longo);
    const seguidos = ordenados.length > 2 && ordenados.every((dia, i) => i === 0 || dia === ordenados[i - 1] + 1);

    const texto = seguidos
        ? `de ${nomes[0]} a ${nomes[nomes.length - 1]}`
        : nomes.length === 1
            ? nomes[0]
            : `${nomes.slice(0, -1).join(', ')} e ${nomes[nomes.length - 1]}`;

    return texto.charAt(0).toUpperCase() + texto.slice(1);
}

export function formatarDuracao(minutos) {
    const horas = Math.floor(minutos / 60);
    const resto = minutos % 60;

    if (horas === 0) return `${resto} min`;
    return resto === 0 ? `${horas} h` : `${horas} h ${resto} min`;
}

// "YYYY-MM-DD" no fuso do aparelho. toISOString() usaria UTC e,
// depois das 21h no Brasil, já mostraria o dia seguinte.
export function dataLocal(data = new Date()) {
    const ano = data.getFullYear();
    const mes = String(data.getMonth() + 1).padStart(2, '0');
    const dia = String(data.getDate()).padStart(2, '0');
    return `${ano}-${mes}-${dia}`;
}

export function proximosDias(quantidade) {
    const hoje = new Date();
    return Array.from({ length: quantidade }, (_, i) => {
        const dia = new Date(hoje.getFullYear(), hoje.getMonth(), hoje.getDate() + i);
        return {
            valor: dataLocal(dia),
            diaDaSemana: diaDaSemanaIso(dia),
            semana: i === 0 ? 'Hoje' : dia.toLocaleDateString('pt-BR', { weekday: 'short' }).replace('.', ''),
            dia: dia.getDate(),
            mes: dia.toLocaleDateString('pt-BR', { month: 'short' }).replace('.', ''),
        };
    });
}

export function formatarDataPorExtenso(valor) {
    const [ano, mes, dia] = valor.split('-').map(Number);
    return new Date(ano, mes - 1, dia).toLocaleDateString('pt-BR', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    });
}

// "2030-01-10 14:00" (formato da API) -> Date no fuso do aparelho, sem passar por UTC
function lerDataHora(valor) {
    const [data, hora = '00:00'] = valor.split(' ');
    const [ano, mes, dia] = data.split('-').map(Number);
    const [h, m] = hora.split(':').map(Number);
    return new Date(ano, mes - 1, dia, h, m);
}

// "qui, 10 jan"
function diaCurto(data) {
    const semana = data.toLocaleDateString('pt-BR', { weekday: 'short' }).replace('.', '');
    const mes = data.toLocaleDateString('pt-BR', { month: 'short' }).replace('.', '');
    return `${semana}, ${data.getDate()} ${mes}`;
}

function horaCurta(data) {
    return data.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
}

// "2030-01-10 14:00" -> "qui, 10 jan · 14:00"
export function formatarDataHora(valor) {
    const data = lerDataHora(valor);
    return `${diaCurto(data)} · ${horaCurta(data)}`;
}

/**
 * Período de agenda fechada, com o fim exclusivo que a API usa:
 * 10/01 00:00 a 11/01 00:00 -> "qui, 10 jan · dia inteiro";
 * 15/01 00:00 a 20/01 00:00 -> "ter, 15 jan a sáb, 19 jan";
 * 10/01 14:00 a 10/01 16:00 -> "qui, 10 jan · 14:00 às 16:00".
 */
export function descreverBloqueio({ inicio, fim }) {
    const de = lerDataHora(inicio);
    const ate = lerDataHora(fim);
    const meiaNoite = d => d.getHours() === 0 && d.getMinutes() === 0;

    if (meiaNoite(de) && meiaNoite(ate)) {
        const ultimoDia = new Date(ate.getFullYear(), ate.getMonth(), ate.getDate() - 1);
        return ultimoDia.getTime() === de.getTime()
            ? `${diaCurto(de)} · dia inteiro`
            : `${diaCurto(de)} a ${diaCurto(ultimoDia)}`;
    }

    if (dataLocal(de) === dataLocal(ate)) {
        return `${diaCurto(de)} · ${horaCurta(de)} às ${horaCurta(ate)}`;
    }

    return `${diaCurto(de)} ${horaCurta(de)} até ${diaCurto(ate)} ${horaCurta(ate)}`;
}

// "83999990000" -> "(83) 99999-0000"; o que não for telefone com DDD volta como veio
export function formatarTelefone(digitos) {
    return digitos.replace(/^(\d{2})(\d{4,5})(\d{4})$/, '($1) $2-$3');
}
