# Como publicar o site e o painel da Agropet

O repositório tem duas partes:

- **Site** (raiz): `index.html`, `style.css`, `script.js`, `ofertas.*` e `assets/`. É estático.
- **Painel** (`admin/`): PHP + banco MySQL. É onde a loja cadastra os produtos que aparecem na seção de ofertas.

A vitrine do site lê os produtos de `admin/catalogo.php`. Se o painel não responder (por exemplo, numa prévia sem PHP), ela mostra os produtos de exemplo, marcados como prévia.

---

## 1. Prévia do site no GitHub Pages (sem o painel)

O GitHub não roda PHP, então aqui aparece só o site, com os produtos de exemplo.

1. No repositório, abra **Settings → Pages**.
2. Em **Build and deployment**, escolha **Deploy from a branch**, branch `main`, pasta `/ (root)`, e salve.
3. Em alguns minutos o endereço aparece no topo da mesma página.

## 2. Hostinger (site + painel)

Dá para fazer tudo antes de usar o domínio da loja: a Hostinger oferece um **domínio temporário** para testar.

1. **Site:** no hPanel, crie o site usando o domínio temporário (ou o domínio da loja, quando for a hora).
2. **Banco de dados:** em *Bancos de dados → MySQL*, crie um banco, um usuário e uma senha. Anote os três (o nome do banco e o do usuário costumam começar com `u123456789_`).
3. **Arquivos:** envie o conteúdo deste repositório para a pasta `public_html` do site, pela integração com Git do hPanel ou pelo Gerenciador de Arquivos.
   Não envie `admin/config.php` nem `admin/dados/` de um computador de teste: eles são criados no passo 4.
4. **Instalar o painel:** abra `https://SEU-ENDERECO/admin/instalar.php` e preencha:
   - os dados do banco do passo 2 (servidor: `localhost`);
   - o nome, o e-mail e a senha de quem vai usar o painel (mínimo de 10 caracteres).
5. **Guarde o código de recuperação** que aparece no final. Ele é o único jeito de criar uma senha nova se ela for esquecida.
6. Entre em `https://SEU-ENDERECO/admin/` e, em **Atualizar lista**, envie o CSV do relatório de produtos do sistema da loja.
7. Com os produtos reais cadastrados, abra `ofertas.js` e troque `EXEMPLO_SE_FALHAR: true` para `false`. Assim, se o painel sair do ar, o site mostra um aviso em vez de preços de exemplo.

**Opcional:** para usar `admin.dominio.com.br`, crie o subdomínio no hPanel apontando para a pasta `public_html/admin`.

## 3. Segurança já incluída

- Login com senha guardada com hash, bloqueio depois de 5 erros por e-mail (ou 10 por conexão) em 15 minutos e sessão que expira.
- Todos os formulários têm proteção contra envio forjado (token).
- A instalação só roda uma vez e, fora do computador de testes, exige os dados reais do banco.
- Fotos são regravadas em WebP (descarta qualquer conteúdo escondido) e a pasta `uploads/` não executa código.
- `inc/`, `dados/` e `config.php` não podem ser abertos pelo navegador (`.htaccess`).
- O painel não aparece no Google (`noindex`).

## 4. Rotina da loja

1. No sistema da loja, exportar o **relatório de produtos em CSV, sem filtros** (colunas Código, Produto, Apresentação, Barras, Venda, Estoque, Categoria e Sub Categoria).
2. No painel, **Atualizar lista** → escolher o arquivo → conferir o resumo → **Atualizar o site**.
3. Em **Ofertas**, buscar os produtos, pôr o preço de oferta e salvar.

A lista manda em preço e estoque. Produto sem estoque nem entra no painel. Se ele já estava lá e zerou, some; quando tem foto ou edição, fica em **Produtos → Guardados** e volta igual quando o estoque voltar.

Em **Fotos**, cada foto é enviada na hora e fica guardada no código do produto: é tirada uma vez só. A mesma foto pode ser usada em outro tamanho com **Usar já salva**. As fotos ficam em `admin/uploads/`; inclua essa pasta nas cópias de segurança da hospedagem.

Produto que não está na lista pode ser cadastrado à mão em **+ Novo**. Se usar o código do sistema, a lista passa a atualizá-lo sem duplicar.

 O que o dono edita (nome, foto, descrição, categoria, oferta, esconder) nunca é desfeito pela lista. Cada produto é reconhecido pelo código do sistema da loja.

Quem já tinha o painel instalado não precisa reinstalar: o banco se atualiza sozinho no primeiro acesso.

## 5. Integração futura com o sistema da loja

Fica desligada até alguém ligar em **Conta → Integração**, que gera uma chave.
Com ela, outro sistema pode mandar preço e estoque por código de barras/SKU para `admin/api/importar.php`.
A integração nunca mexe em foto, descrição, oferta ou publicação, e produto novo entra pausado.
Os detalhes técnicos aparecem na própria tela de integração.

## Teste local (para quem desenvolve)

Com PHP 8.1+ instalado: `php -S 127.0.0.1:5516 -t .` dentro desta pasta, e abra `http://localhost:5516/admin/instalar.php`.
No computador local dá para escolher "Arquivo local (só para teste)" no lugar do MySQL.
