<?php
class phpMQTT {
    private $socket; private $msgid = 1; public $keepalive = 10;
    private $timespec; private $username; private $password;
    private $hostname; private $port; private $clientid;

    public function __construct($address, $port, $clientid) {
        $this->hostname = $address; $this->port = $port; $this->clientid = $clientid;
    }
    public function connect($clean = true, $will = null, $va = null, $pa = null) {
        if($va !== null) { $this->username = $va; $this->password = $pa; }
        $context = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
        $this->socket = stream_socket_client("tls://".$this->hostname.":".$this->port, $errno, $errstr, 6, STREAM_CLIENT_CONNECT, $context);
        if (!$this->socket) { return false; }
        stream_set_timeout($this->socket, 5); $buffer = "";
        $buffer .= chr(0x00).chr(0x04).chr(0x4d).chr(0x51).chr(0x54).chr(0x54).chr(0x04);
        $var = 0; if($clean) $var += 2;
        if($this->username != null) { $var += 128; $var += 64; }
        $buffer .= chr($var).chr(0x00).chr($this->keepalive);
        $buffer .= $this->strlength($this->clientid);
        if($this->username != null) { $buffer .= $this->strlength($this->username).$this->strlength($this->password); }
        $header = chr(0x10).chr(strlen($buffer)); fwrite($this->socket, $header.$buffer);
        $response = fread($this->socket, 4); return (ord($response[3]) == 0);
    }
    public function publish($topic, $content, $qos = 0, $retain = 0) {
        $buffer = $this->strlength($topic).$content;
        if($qos > 0) { $this->msgid++; $buffer .= chr($this->msgid >> 8).chr($this->msgid & 0xff); }
        $header = chr(0x30 | ($qos << 1) | $retain).$this->setmsglength(strlen($buffer));
        fwrite($this->socket, $header.$buffer);
    }
    public function close() { if($this->socket) fclose($this->socket); }
    private function strlength($str) { $len = strlen($str); return chr($len >> 8).chr($len & 0xff).$str; }
    private function setmsglength($len) { $string = ""; do { $digit = $len % 128; $len = floor($len / 128); if ($len > 0) $digit = ($digit | 0x80); $string .= chr($digit); } while ($len > 0); return $string; }
}
