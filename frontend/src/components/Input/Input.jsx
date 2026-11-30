import Form from 'react-bootstrap/Form';
import ControleSenha from './ControleSenha.jsx';
import './Input.css';

function Input({ id, titulo, tipo = 'text', textoDeFundo, texto, placeholder, value, onChange, onSubmit, semFormulario = false, erro, className = '', ...props }) {
  const ph = textoDeFundo ?? texto ?? placeholder;
  const Container = semFormulario ? 'div' : Form;
  const Controle = tipo === 'password' ? ControleSenha : Form.Control;

  return (
    <Container className="w-100" onSubmit={onSubmit}>
      <Form.Group className={`input-container ${className}`.trim()} controlId={id}>
        {titulo && <Form.Label>{titulo}</Form.Label>}
        <Controle
          maxLength={tipo === 'search' ? 100 : tipo === 'email' ? 254 : tipo === 'password' ? 1024 : tipo === 'text' ? 255 : undefined}
          type={tipo}
          placeholder={ph}
          value={value}
          onChange={onChange}
          className={className}
          isInvalid={Boolean(erro)}
          aria-describedby={erro ? `${id}-erro` : undefined}
          {...props}
        />
        {erro && <Form.Control.Feedback type="invalid" id={`${id}-erro`}>{erro}</Form.Control.Feedback>}
      </Form.Group>
    </Container>
  );
}

export default Input;
