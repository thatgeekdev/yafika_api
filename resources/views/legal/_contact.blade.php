<p>
    Pode contactar-nos
    @if (config('app.support_email')) por e-mail para <a href="mailto:{{ config('app.support_email') }}">{{ config('app.support_email') }}</a>@endif
    @if (config('app.support_email') && config('app.support_phone')) ou @endif
    @if (config('app.support_phone')) pelo telefone {{ config('app.support_phone') }}@endif
    @if (! config('app.support_email') && ! config('app.support_phone')) através da opção de ajuda dentro da aplicação @endif.
</p>
