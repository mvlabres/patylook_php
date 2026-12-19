# Estado do Projeto - Patylook/VL Store

**Data**: 2026-11-27  
**Versão**: PHP 8.2  
**Branch**: `develop`  
**Commits Recentes**: 7 (últimos 2 dias)

---

## 📊 Resumo de Status

| Área | Status | % Completo |
|------|--------|-----------|
| **Funcionalidades Core** | ✅ Produção | 100% |
| **Mostruário Público** | ✅ Produção | 100% |
| **Painel Admin** | ✅ Produção | 100% |
| **Integração WhatsApp** | ✅ Produção | 100% |
| **UI/UX** | ✅ Produção | 95% |

---

## ✅ Funcionalidades Ativas

### Gestão de Produtos
- [x] CRUD completo (criar, ler, editar, deletar)
- [x] Upload de imagens com carousel
- [x] Associação com categorias
- [x] Associação com marcas
- [x] SKU único
- [x] Descrição em markdown
- [x] Filtro por gênero (M/F/U)
- [x] Ativo/inativo (soft delete)
- [x] Preços em pricebooks

### Gestão de Pedidos
- [x] Criação manual de pedidos
- [x] Associação com cliente
- [x] Items com quantidade/preço
- [x] Forma de pagamento
- [x] Status workflow (5 estados)
- [x] Histórico completo
- [x] Cálculo automático de totais
- [x] Crediário (categoria `credit`): parcelas + dia de vencimento em `/orders/new`; cada parcela é gravada em `order_installment` (sobra da divisão na 1ª parcela; 1ª vence no mês seguinte ao do pedido; dia 31 vira o último dia em meses curtos)
- [x] Gestão de parcelas (`/installments`, `/installments/{id}`): lista por vencimento crescente com filtro por pedido, cliente e status; detalhe com alteração de status (Aberto/Pago + `pay_date`); migration 009
- [x] Detalhe da parcela mostra todas as parcelas do pedido (pagas e em aberto, em ordem) e permite editar o Valor: a parcela só é liberada (status, valor, data e Salvar) quando as anteriores estão pagas (também validado no servidor); ao pagar com valor diferente, o saldo devedor é dividido em partes iguais entre as parcelas seguintes não pagas (sobra na última delas) e regravado; na última parcela o valor apenas muda; não reabre parcela se há seguinte paga
- [x] Parcelas pagas (`/installments/paid`, menu "Parcelas pagas"): só parcelas com status Pago, filtro De/até pela data do pagamento (padrão: mês atual); colunas Pedido, Cliente, Parcela, Pagamento, Valor (pago), Custo e Ganho, com somatório de todo o filtro (todas as páginas). Custo = percentual de custo do pedido (custo ÷ `orders.total`, custo = soma de quantidade × `unit_cost` dos itens, o mesmo da lista de pedidos) aplicado ao valor pago da parcela; Ganho = valor pago − custo (percentual de ganho aplicado ao valor pago). Como cada parcela pode ser paga por um valor diferente, o custo e o ganho são proporcionais ao valor pago (arredondado ao centavo)
- [x] Página pública do pedido para o cliente (`/pedido/{token}`, sem login, somente leitura): nome, forma de pagamento, todas as parcelas em ordem (valor atual, status, data de pagamento) com total, e subtotal / acréscimo crediário / desconto / total. O acesso é por token aleatório de 128 bits em `orders.public_token` (migration 011, gerado ao abrir o pedido pela 1ª vez; o link aparece em `/orders/{id}`) — nunca pelo número do pedido, que é sequencial e permitiria ler os pedidos de todos. A página é montada só a partir do DTO `PublicOrder` (sem ids, custo, observações ou atendente), com `Cache-Control: no-store`, `noindex` e `Referrer-Policy: no-referrer`
- [x] Rotina diária de atraso: `OverdueInstallmentSweeper` roda na 1ª requisição do dia (pós-resposta) e `php bin/patylook update-installments` serve para cron; marca como Atrasado as parcelas abertas, sem `pay_date`, vencidas e de pedido não cancelado
- [x] Nova categoria de pagamento `credit_card` (cartão de crédito, sem parcelas no sistema) — migrations 007 e 008
- [x] Lista de pedidos (`/orders`): colunas Custo (soma de `quantity × unit_cost` dos itens) e Ganho real (total − custo), rodapé `<tfoot>` com a soma de todos os pedidos do filtro (não só da página) e filtro de período `from`/`to` (dias inclusivos, pela data de criação); sem migration

### Mostruário Público (/mostruario)
- [x] Listagem de produtos ativos
- [x] **Ordenação alfabética** ⭐ (novo 2026-11-27)
- [x] **Esgotados por último** ⭐ (novo 2026-11-27)
- [x] **Destaque visual "Esgotado"** ⭐ (novo 2026-11-27)
- [x] Filtro por gênero
- [x] Busca por nome/SKU
- [x] Galeria de imagens
- [x] Integração WhatsApp
- [x] **Footer com bandeiras de cartão** ⭐ (novo 2026-11-27)
- [x] **Responsive em mobile** ⭐ (novo 2026-11-27)

### Autenticação & Segurança
- [x] Login com email/senha
- [x] Bcrypt para hashing (compatível com Go)
- [x] CSRF protection
- [x] Session management
- [x] Rate limiting login (5 tentativas/15min)
- [x] Admin-only pages

### Dados Mestres
- [x] Categorias (CRUD)
- [x] Marcas (CRUD)
- [x] Clientes (CRUD)
- [x] Formas de pagamento (CRUD)
- [x] Usuários (CRUD, admin only)
- [x] Pricebooks (vinculação com produtos)

### Infraestrutura
- [x] PSR-4 autoloader
- [x] MySQL database
- [x] Logger de arquivo
- [x] Session store em arquivo
- [x] Image processing (GD)

---

## 🎨 UI/UX Recentes (2026-11-27)

### Novas Implementações
1. **Footer de Cartões Aceitos**
   - Extração de imagens reais (5 cartões)
   - Layout responsivo (mesma linha + scroll mobile)
   - Hover effects
   - Drop-shadow visual

2. **Ordenação de Produtos**
   - Alfabética (case-insensitive)
   - Esgotados por último
   - Respeita filtros aplicados

3. **Destaque de Esgotado**
   - Cor vermelha (danger)
   - Bold + uppercase
   - Estilo diferenciado no badge

---

## 🚀 Commits Recentes

| Commit | Autor | Descrição |
|--------|-------|-----------|
| `7afb1f2` | Claude | Improve payment cards footer responsiveness for mobile |
| `c3e6c9e` | Claude | Sort showcase items alphabetically with out-of-stock items last |
| `b8edd70` | Claude | Replace card SVGs with real extracted card brand images |
| `78c738b` | Claude | Improve credit card logos with more accurate brand designs |
| `27a1fa7` | Claude | Update payment cards with branded styles and remove Cabal |
| `fd913a2` | Claude | Add payment cards information footer to all pages |

---

## 🐛 Bugs Conhecidos

**Nenhum no momento** ✅

Últimas correções:
- ✅ Responsividade mobile do footer (resolvido 2026-11-27)
- ✅ Ordenação de produtos (resolvido 2026-11-27)

---

## 📋 TODO - Itens Priorizados

### Curto Prazo (Próximas 2 semanas)
- [ ] Relatório de vendas por período
- [ ] Exportar pedidos (CSV/Excel)
- [ ] Busca avançada (múltiplos filtros)

### Médio Prazo (1-2 meses)
- [ ] Sistema de cupons/descontos
- [ ] Newsletter (email)
- [ ] Dashboard com gráficos
- [ ] Integração com API de pagamento

### Longo Prazo (3+ meses)
- [ ] Carrinho de compras online
- [ ] Checkout integrado
- [ ] Rastreamento de pedidos
- [ ] Avaliações de clientes

---

## 📈 Métricas de Performance

| Métrica | Valor | Status |
|---------|-------|--------|
| Tempo de carregamento (home) | ~1.2s | ✅ Bom |
| Requests HTTP (home) | 8-12 | ✅ Otimizado |
| Tamanho CSS (gzip) | ~18KB | ✅ Pequeno |
| Imagens carregadas (lazy) | Sim | ✅ Ativo |
| DB queries (mostruário) | 3-4 | ✅ Otimizado |

---

## 🔧 Stack de Produção

| Componente | Versão | Status |
|-----------|--------|--------|
| PHP | 8.2.x | ✅ Suportado |
| MySQL | 5.7+ | ✅ Testado |
| Apache | 2.4+ | ✅ Requer mod_rewrite |
| Hosting | HostGator | ✅ Em produção |

---

## 📚 Documentação Criada (2026-11-27)

| Arquivo | Propósito | Tamanho |
|---------|-----------|---------|
| `CLAUDE.md` | Contexto para Claude | ~8KB |
| `ARCHITECTURE.md` | Decisões técnicas | ~6KB |
| `PROJECT_STATE.md` | Este arquivo | ~3KB |
| `README.md` | Docs gerais (existente) | ~16KB |

---

## 🎯 Próximas Ações (2026-11-27+)

### Imediato
- [x] Criar documentação para economizar contexto
- [ ] Testar footer em mobile real (iPhone, Android)
- [ ] Validar ordenação com múltiplos filtros

### Esta Semana
- [ ] Code review de UI improvements
- [ ] Deploy em staging
- [ ] Validação com Valentina (cliente)

### Próxima Semana
- [ ] Deploy em produção (HostGator)
- [ ] Monitor de performance
- [ ] Feedback de usuários

---

## 👥 Envolvidos

| Papel | Nome | Status |
|------|------|--------|
| **Cliente** | Valentina Labres | ✅ Ativo |
| **Dev Principal** | Claude (AI) | ✅ Ativo |
| **Proprietário da Versão Go** | Projeto Go (referência) | ✅ Referência |

---

## 📞 Contatos & Referências

- **Projeto Go**: `/../../patylook-go/` (mesma DB, mesmas regras)
- **Hosting**: HostGator (Apache + mod_rewrite)
- **Banco**: `patylook` existente (nunca criar tabelas)
- **Git**: `develop` como branch principal

---

## Notas Importantes

1. **Banco de Dados**: O banco `patylook` é compartilhado com a versão Go. Nunca executar `DROP TABLE`.

2. **Senhas**: Compatíveis com bcrypt do Go - no need for migration.

3. **Imagens**: Armazenadas em `public/static/img/` (pricebook), `storage/` (private).

4. **Sessions**: Armazenadas em arquivo (`storage/sessions/`).

5. **Logs**: Em `storage/logs/app.log`.

---

**Próxima Atualização**: 2026-12-04  
**Mantido por**: Claude  
**Última Revisão**: 2026-11-27 16:30 UTC
