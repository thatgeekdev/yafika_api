@extends('legal.layout')
@section('title', 'Política de privacidade')
@section('content')
<p>Esta política explica que dados pessoais as aplicações <strong>Yafika</strong> (clientes) e <strong>Yafika Entregador</strong> recolhem, para quê os usamos e que direitos tem. Quem trata os dados é {{ config('app.company_name') }}, na Beira, Moçambique.</p>

<h2>1. Que dados recolhemos</h2>
<table>
    <tr><th>Dado</th><th>Quem</th><th>Para quê</th></tr>
    <tr><td>Nome e número de telefone</td><td>Todos</td><td>Criar e proteger a conta, verificar o número por SMS, contactar sobre um pedido.</td></tr>
    <tr><td>E-mail (opcional)</td><td>Todos</td><td>Acesso à conta e contacto.</td></tr>
    <tr><td>Moradas de entrega e a sua localização no mapa</td><td>Clientes</td><td>Entregar o pedido no sítio certo e calcular a entrega.</td></tr>
    <tr><td>Pedidos, valores e forma de pagamento</td><td>Clientes</td><td>Processar o pedido, mostrar o histórico, pagamentos e reembolsos.</td></tr>
    <tr><td>Localização do telemóvel, enquanto está online</td><td>Entregadores</td><td>Atribuir entregas próximas e acompanhar a entrega. Só é enviada com a aplicação aberta.</td></tr>
    <tr><td>Fotografia do rosto, documento de identificação e matrícula</td><td>Entregadores</td><td>Verificar a identidade antes de aprovar a candidatura.</td></tr>
    <tr><td>Avaliações e pedidos de ajuda</td><td>Todos</td><td>Melhorar o serviço e resolver problemas.</td></tr>
    <tr><td>Registo de acções importantes (por exemplo, suspender uma conta)</td><td>Todos</td><td>Segurança e prevenção de fraude.</td></tr>
</table>
<p>Não recolhemos números de cartões. Não vendemos os seus dados e não mostramos publicidade.</p>

<h2>2. Com quem os partilhamos</h2>
<ul>
    <li><strong>A loja</strong> onde faz o pedido vê o que pediu e o seu nome, para preparar o pedido.</li>
    <li><strong>O entregador</strong> da sua entrega vê o seu nome, o bairro e a morada de entrega, e o seu telefone quando necessário para entregar.</li>
    <li><strong>Prestadores de serviço</strong> que usamos para funcionar (alojamento do servidor, envio de SMS e processamento de pagamentos), apenas para esse fim.</li>
    <li><strong>Autoridades</strong>, quando a lei o exigir.</li>
</ul>

<h2>3. Os documentos dos entregadores</h2>
<p>A fotografia e o documento de identificação ficam guardados em armazenamento privado. Só a equipa autorizada da Yafika os pode ver, e apenas para analisar a candidatura.</p>

<h2>4. Segurança</h2>
<p>A comunicação entre a aplicação e o servidor é cifrada (HTTPS). As palavras-passe são guardadas de forma protegida e o acesso do pessoal da Yafika aos dados é limitado ao que cada função precisa.</p>

<h2>5. Durante quanto tempo guardamos os dados</h2>
<p>Guardamos os dados enquanto a conta existir e durante o tempo necessário para cumprir as finalidades acima e as obrigações legais. Os registos financeiros (pedidos pagos, reembolsos, liquidações) têm de ser conservados e não podem ser apagados, mas podem deixar de estar associados a si quando a conta é eliminada, na medida em que a lei o permita.</p>

<h2>6. Os seus direitos</h2>
<p>Pode pedir-nos para ver os dados que temos sobre si, corrigi-los ou eliminar a sua conta. Veja como eliminar a conta em <a href="{{ route('legal.delete-account') }}">Eliminar conta</a>. Pode também desligar a localização nas definições do telemóvel; sem ela, algumas funções (por exemplo, receber entregas) deixam de funcionar.</p>

<h2>7. Crianças</h2>
<p>As aplicações destinam-se a maiores de 18 anos.</p>

<h2>8. Alterações a esta política</h2>
<p>Se a alterarmos, publicamos a nova versão nesta página com a data de actualização.</p>

<h2>9. Contacto</h2>
@include('legal._contact')
@endsection
