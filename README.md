# Minha Compra Inteligente

Aplicativo web instalável (PWA) para controlar compras de supermercado, sacolão, açougue e atacarejo, com estoque doméstico, comparação de preços, promoções e economia familiar. Feito em Laravel e MySQL, em português do Brasil e em reais.

## Situação

| Etapa | Conteúdo | Situação |
|---|---|---|
| 1. Fundação | Cadastro, login, recuperação de senha, famílias com convite, menu Início/Despensa/Compras/Ofertas/Perfil, PWA | Pronta |
| 2. Núcleo usável | Despensa, lista inteligente, modo compras, painel com números reais | Pronta |
| 3. Preços reais | NFC-e (QR Code), código de barras, comparador e histórico de preços, financeiro | Pronta |
| 4. IA e lançamento | Foto de cupom e encartes com IA, ofertas vantajosas, avisos, receitas e congelados, backup, termos e privacidade | Pronta |

Regra do projeto: **nenhum preço é inventado**. Valores só aparecem quando foram registrados por quem usa o app (cupom, compra ou cadastro manual).

## Inteligência artificial

A leitura de foto de cupom, a importação de encartes (foto ou PDF) e as sugestões de receitas usam o Claude, da Anthropic, pelo SDK oficial em PHP (`app/Services/Ai`). Basta colocar `ANTHROPIC_API_KEY` no `.env`; sem chave, esses botões avisam que o recurso não está ativo e o resto do app funciona normalmente. Tudo o que a IA lê passa por uma tela de conferência antes de ser salvo, e as fotos não são guardadas.

## Como funciona o compartilhamento

Cada pessoa tem sua conta e participa de uma ou mais **famílias**. Tudo o que for doméstico (estoque, listas, despesas) pertence a uma família e só é visto pelos membros dela. Novos modelos de dados devem usar o trait `App\Models\Concerns\BelongsToFamily`, que filtra as consultas e preenche o `family_id` automaticamente.

O administrador da família convida pelo link ou pelo código mostrado em **Perfil**, pode gerar um código novo (o antigo para de funcionar) e remover membros.

## Rodar no computador

Requisitos: PHP 8.3 ou mais novo, Composer, Node 20 ou mais novo.

```bash
composer install
cp .env.example .env
php artisan key:generate
# Para testar sem MySQL, troque no .env: DB_CONNECTION=sqlite (e apague as linhas DB_HOST a DB_PASSWORD)
php artisan migrate
npm install && npm run build
php artisan serve
```

Testes: `php artisan test`.

Os arquivos compilados de `public/build` ficam no repositório de propósito, porque a hospedagem compartilhada não roda `npm`. Depois de mudar CSS ou JS, rode `npm run build` e inclua `public/build` no commit.

## Publicar

Veja [docs/PUBLICAR-STAYCLOUD.md](docs/PUBLICAR-STAYCLOUD.md).
