<x-filament-panels::page>
    <p style="font-size: 14px; color: #5C5348;">
        Changes apply straight away. Owner always has everything, riders never sign in, and only owners can manage the team.
    </p>
    <div style="overflow-x: auto; background: #fff; border: 1px solid #EADFCF; border-radius: 16px;">
        <table style="width: 100%; min-width: 720px; border-collapse: collapse; font-size: 14px;">
            <thead>
                <tr style="border-bottom: 1px solid #EADFCF;">
                    <th scope="col" style="padding: 14px 18px; text-align: left;">Permission</th>
                    @foreach ($roles as $role)
                        <th scope="col" style="padding: 14px 10px; text-align: center; width: 110px;">{{ $role->label() }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr wire:key="row-{{ $row['ability']->value }}" style="border-bottom: 1px solid #F0E6D8;">
                        <th scope="row" style="padding: 12px 18px; text-align: left; font-weight: 500;">
                            {{ $row['ability']->label() }}
                        </th>
                        @foreach ($row['cells'] as $cell)
                            <td style="padding: 12px 10px; text-align: center;">
                                @if ($cell['editable'])
                                    <button
                                        type="button"
                                        role="switch"
                                        aria-checked="{{ $cell['on'] ? 'true' : 'false' }}"
                                        aria-label="{{ $cell['role']->label() }}: {{ $row['ability']->label() }}"
                                        wire:click="toggle('{{ $cell['role']->value }}', '{{ $row['ability']->value }}')"
                                        wire:loading.attr="disabled"
                                        style="position: relative; width: 44px; height: 26px; border-radius: 999px; cursor: pointer; background: {{ $cell['on'] ? '#2F5214' : '#CDBFAB' }};"
                                    >
                                        <span style="position: absolute; top: 3px; left: {{ $cell['on'] ? '21px' : '3px' }}; width: 20px; height: 20px; border-radius: 50%; background: #fff;"></span>
                                    </button>
                                @else
                                    <span
                                        role="img"
                                        aria-label="{{ $cell['role']->label() }} {{ $cell['on'] ? 'can' : 'cannot' }}: {{ $row['ability']->label() }}"
                                        style="font-weight: 700; color: {{ $cell['on'] ? '#2F5214' : '#A89A88' }};"
                                    >{{ $cell['on'] ? '✓' : '–' }}</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
