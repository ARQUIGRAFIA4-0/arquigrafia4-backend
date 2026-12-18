<?php

namespace App\Http\Requests\Image;

use Illuminate\Foundation\Http\FormRequest;

class SearchImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function queryParameters(): array
    {
        return [
            'q' => ['description' => 'Busca de texto em títulos, assuntos, descrições, contribuidores, títulos de obra e endereço. Todas as palavras precisam aparecer (E), cada uma em qualquer um desses campos, e valem como prefixo ("mosaico" encontra "mosaicos"). Conectores como "de" e "da" e palavras de uma letra são ignorados; palavras de duas letras, como "sé", precisam aparecer como palavra inteira no título, assunto, contribuidor, título de obra ou endereço. Sem `sort_by`, as imagens com todas as palavras no título vêm primeiro.', 'example' => 'No-example'],
            'title' => ['description' => 'Filtra por título da imagem (busca parcial).', 'example' => 'No-example'],
            'contributor' => ['description' => 'Filtra por nome do contribuidor (busca parcial).', 'example' => 'No-example'],
            'location' => ['description' => 'Filtra por localização da imagem (busca parcial pelo rótulo legível).', 'example' => 'No-example'],
            'tombo' => ['description' => 'Filtra pelo número de tombo (inventário): traz as imagens cujo tombo começa com o texto buscado, sem diferenciar maiúsculas de minúsculas.', 'example' => 'FAr78'],
            'subject' => ['description' => 'Filtra por UUIDs de assuntos. Com vários valores, a imagem precisa ter todos (E).', 'type' => 'string[]', 'example' => 'No-example'],
            'subject.*' => ['description' => '', 'example' => null],
            'subject_term' => ['description' => 'Filtra por termos de assunto (busca parcial). Com vários valores, a imagem precisa ter todos (E).', 'type' => 'string[]', 'example' => 'No-example'],
            'subject_term.*' => ['description' => '', 'example' => null],
            'work' => ['description' => 'Filtra por UUIDs de obras. Com vários valores, a imagem precisa estar vinculada a todas (E).', 'type' => 'string[]', 'example' => 'No-example'],
            'work.*' => ['description' => '', 'example' => null],
            'technique' => ['description' => 'Filtra por UUIDs de técnicas (vrac-techniques). Também retorna imagens com um assunto (tag) de mesmo texto. Com vários valores, a imagem precisa ter todas (E).', 'type' => 'string[]', 'example' => 'No-example'],
            'technique.*' => ['description' => '', 'example' => null],
            'work_type' => ['description' => 'Filtra por UUIDs de tipos de obra (vrac-work-types). Também retorna imagens com um assunto (tag) de mesmo texto. Com vários valores, a imagem precisa ter todos (E).', 'type' => 'string[]', 'example' => 'No-example'],
            'work_type.*' => ['description' => '', 'example' => null],
            'material' => ['description' => 'Filtra por UUIDs de materiais (vrac-materials). Também retorna imagens com um assunto (tag) de mesmo texto. Com vários valores, a imagem precisa ter todos (E).', 'type' => 'string[]', 'example' => 'No-example'],
            'material.*' => ['description' => '', 'example' => null],
            'style_period' => ['description' => 'Filtra por UUIDs de períodos/estilos (vrac-style-periods). Também retorna imagens com um assunto (tag) de mesmo texto. Com vários valores, a imagem precisa ter todos (E).', 'type' => 'string[]', 'example' => 'No-example'],
            'style_period.*' => ['description' => '', 'example' => null],
            'cultural_context' => ['description' => 'Filtra por UUIDs de contextos culturais (vrac-cultural-contexts). Também retorna imagens com um assunto (tag) de mesmo texto. Com vários valores, a imagem precisa ter todos (E).', 'type' => 'string[]', 'example' => 'No-example'],
            'cultural_context.*' => ['description' => '', 'example' => null],
            'date_from' => ['description' => 'Filtra imagens com data mais antiga >= este valor (formato: AAAA-MM-DD).', 'example' => '1900-01-01'],
            'date_to' => ['description' => 'Filtra imagens com data mais recente <= este valor (formato: AAAA-MM-DD).', 'example' => '1910-12-31'],
            'work_date_from' => ['description' => 'Filtra imagens cujas obras têm data mais antiga >= este valor (formato: AAAA-MM-DD).', 'example' => '1950-01-01'],
            'work_date_to' => ['description' => 'Filtra imagens cujas obras têm data mais recente <= este valor (formato: AAAA-MM-DD).', 'example' => '1980-12-31'],
            'user_id' => ['description' => 'Filtra imagens enviadas por um usuário específico (UUID).', 'example' => 'No-example'],
            'collective_id' => ['description' => 'Filtra por coletivo. Envie um UUID para um coletivo específico, ou envie sem valor (`?collective_id=`) para retornar apenas imagens pessoais.', 'example' => 'No-example'],
            'license' => ['description' => 'Filtra por licença(s) Creative Commons. Para múltiplas licenças, repita o parâmetro: `?license[]=BY&license[]=CC0` (retorna imagens com qualquer uma delas, já que cada imagem tem uma única licença).', 'type' => 'string[]', 'example' => 'No-example'],
            'license.*' => ['description' => 'Uma licença Creative Commons. Para múltiplas licenças, repita o parâmetro: `?license[]=BY&license[]=CC0`.', 'example' => 'BY'],
            'binomial' => ['description' => 'Filtra por características avaliadas pelos usuários. Chave = ID do binômio, valor = `left` ou `right`. Ex: `?binomial[1]=left&binomial[3]=right`.', 'example' => 'No-example'],
            'binomial.*' => ['description' => 'Lado do binômio: `left` (palavra esquerda) ou `right` (palavra direita).', 'example' => 'left'],
            'sort_by' => ['description' => 'Campo de ordenação: `created_at`, `title` ou `date`. Padrão: por relevância quando há `q`; sem `q`, ordem aleatória.', 'example' => 'created_at'],
            'sort_order' => ['description' => 'Direção da ordenação: `asc` ou `desc`.', 'example' => 'desc'],
            'per_page' => ['description' => 'Resultados por página (mín: 1, máx: 100, padrão: 50).', 'example' => 5],
        ];
    }

    public function rules(): array
    {
        return [
            'q' => 'nullable|string|max:255',
            'title' => 'nullable|string|max:255',
            'contributor' => 'nullable|string|max:255',
            'location' => 'nullable|string|max:255',
            'tombo' => 'nullable|string|max:64',
            'subject' => 'nullable|array',
            'subject.*' => 'uuid',
            'subject_term' => 'nullable|array',
            'subject_term.*' => 'string|max:255',
            'work' => 'nullable|array',
            'work.*' => 'uuid',
            'technique' => 'nullable|array',
            'technique.*' => 'uuid',
            'work_type' => 'nullable|array',
            'work_type.*' => 'uuid',
            'material' => 'nullable|array',
            'material.*' => 'uuid',
            'style_period' => 'nullable|array',
            'style_period.*' => 'uuid',
            'cultural_context' => 'nullable|array',
            'cultural_context.*' => 'uuid',
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d',
            'work_date_from' => 'nullable|date_format:Y-m-d',
            'work_date_to' => 'nullable|date_format:Y-m-d',
            'user_id' => 'nullable|uuid',
            'collective_id' => 'sometimes|nullable|uuid',
            'license' => 'nullable|array',
            'license.*' => 'string|in:BY,BY-SA,BY-ND,BY-NC,BY-NC-SA,BY-NC-ND,CC0',
            'binomial' => 'nullable|array',
            'binomial.*' => 'string|in:left,right',
            'sort_by' => 'nullable|string|in:created_at,title,date',
            'sort_order' => 'nullable|string|in:asc,desc',
            'per_page' => 'nullable|integer|min:1|max:100',
        ];
    }
}
