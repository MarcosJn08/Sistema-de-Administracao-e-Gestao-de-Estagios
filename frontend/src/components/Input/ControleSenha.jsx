import { useState } from 'react';
import Form from 'react-bootstrap/Form';
import { Eye, EyeOff } from 'lucide-react';
import './ControleSenha.css';

export default function ControleSenha({ disabled, ...props }) {
  const [visivel, setVisivel] = useState(false);
  const Icone = visivel ? EyeOff : Eye;

  return (
    <div className="controle-senha">
      <Form.Control maxLength={1024} {...props} disabled={disabled} type={visivel ? 'text' : 'password'} />
      <button type="button" disabled={disabled} className="controle-senha-alternar"
        aria-label={visivel ? 'Ocultar senha' : 'Mostrar senha'}
        onClick={() => setVisivel((valor) => !valor)}>
        <Icone size={18} aria-hidden="true" />
      </button>
    </div>
  );
}
