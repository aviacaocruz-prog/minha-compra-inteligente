# Minha Compra Inteligente

- App Laravel 13 + MySQL/MariaDB, Blade + Tailwind 4 (Vite), PWA. Interface e mensagens em pt-BR, valores em reais (`brl()` e `parse_brl()` em `app/Support/helpers.php`).
- Nunca inventar preços nem dados de exemplo exibidos ao usuário: só mostrar valores registrados.
- Dados domésticos pertencem a uma família: use o trait `App\Models\Concerns\BelongsToFamily` e o middleware `family` nas rotas.
- Rotas em português (`/despensa`, `/compras`...). Layouts em `resources/views/components/layouts`.
- `public/build` é versionado (hospedagem compartilhada sem npm): rode `npm run build` após mudar CSS/JS.
- Testes: `php artisan test`.
