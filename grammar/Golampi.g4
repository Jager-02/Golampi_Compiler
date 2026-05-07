grammar Golampi;

// ─── Palabras Reservadas ──────────────────────────────────────────────────────
VAR      : 'var';
CONST    : 'const';
FUNC     : 'func';
IF       : 'if';
ELSE     : 'else';
FOR      : 'for';
SWITCH   : 'switch';
CASE     : 'case';
DEFAULT  : 'default';
RETURN   : 'return';
BREAK    : 'break';
CONTINUE : 'continue';
NIL      : 'nil';
TRUE     : 'true';
FALSE    : 'false';

// ─── Tipos de Datos ───────────────────────────────────────────────────────────
INT32   : 'int32';
FLOAT32 : 'float32';
BOOL    : 'bool';
RUNE    : 'rune';
STRING  : 'string';

// ─── Operadores y Símbolos ────────────────────────────────────────────────────
PLUS       : '+';
MINUS      : '-';
STAR       : '*';
SLASH      : '/';
PERCENT    : '%';
EQ         : '==';
NEQ        : '!=';
LT         : '<';
GT         : '>';
LEQ        : '<=';
GEQ        : '>=';
AND        : '&&';
OR         : '||';
NOT        : '!';
ASSIGN     : '=';
DECL_ASSIGN: ':=';
PLUS_ASSIGN: '+=';
MIN_ASSIGN : '-=';
MUL_ASSIGN : '*=';
DIV_ASSIGN : '/=';
INC        : '++';
DEC        : '--';
LPAREN     : '(';
RPAREN     : ')';
LBRACE     : '{';
RBRACE     : '}';
LBRACKET   : '[';
RBRACKET   : ']';
COMMA      : ',';
COLON      : ':';
SEMI       : ';';
DOT        : '.';
AMP        : '&';
QUESTION   : '?';

// ─── Literales ────────────────────────────────────────────────────────────────
FLOAT_LIT  : [0-9]+ '.' [0-9]+;
INT_LIT    : [0-9]+;
STRING_LIT : '"' (~["\r\n])* '"';
RUNE_LIT   : '\'' . '\'';

// ─── Identificadores ──────────────────────────────────────────────────────────
ID : [a-zA-Z_] [a-zA-Z0-9_]*;

// ─── Ignorados ────────────────────────────────────────────────────────────────
LINE_COMMENT  : '//' ~[\r\n]* -> skip;
BLOCK_COMMENT : '/*' .*? '*/' -> skip;
WS            : [ \t\r\n]+ -> skip;

// ═══════════════════════════════════════════════════════════════════════════════
// REGLAS SINTÁCTICAS (Parser Rules)
// ═══════════════════════════════════════════════════════════════════════════════

// ─── Raíz ─────────────────────────────────────────────────────────────────────
program
    : declaration* EOF
    ;

// ─── Declaraciones ────────────────────────────────────────────────────────────
declaration
    : varDecl
    | constDecl
    | funcDecl
    ;

varDecl
    : VAR idList type (ASSIGN exprList)?
    ;

constDecl
    : CONST ID type ASSIGN expr
    ;

funcDecl
    : FUNC ID LPAREN params? RPAREN typeList? block
    ;

params
    : param (COMMA param)*
    ;

param
    : idList type
    ;

typeList
    : type
    | LPAREN type (COMMA type)* RPAREN
    ;

type
    : INT32
    | FLOAT32
    | BOOL
    | RUNE
    | STRING
    | LBRACKET expr RBRACKET type
    | STAR type
    ;

idList
    : ID (COMMA ID)*
    ;

exprList
    : expr (COMMA expr)*
    ;

// ─── Bloques y Sentencias ─────────────────────────────────────────────────────
block
    : LBRACE statement* RBRACE
    ;

statement
    : varDecl
    | shortVarDecl
    | constDecl
    | ifStmt
    | switchStmt
    | forStmt
    | transferStmt
    | exprStmt
    | block
    ;

shortVarDecl
    : idList DECL_ASSIGN exprList
    ;

ifStmt
    : IF expr block (ELSE (ifStmt | block))?
    ;

switchStmt
    : SWITCH expr? LBRACE caseClause* defaultClause? RBRACE
    ;

caseClause
    : CASE exprList COLON statement*
    ;

defaultClause
    : DEFAULT COLON statement*
    ;

forStmt
    : FOR (forClause | expr)? block
    ;

forClause
    : (shortVarDecl | exprStmt)? SEMI expr? SEMI exprStmt?
    ;

transferStmt
    : RETURN exprList?
    | BREAK
    | CONTINUE
    ;

exprStmt
    : expr ((ASSIGN | PLUS_ASSIGN | MIN_ASSIGN | MUL_ASSIGN | DIV_ASSIGN) expr)?
    ;

// ─── Expresiones (precedencia ascendente via recursividad izquierda) ──────────
expr
    : expr DOT ID                                              # memberExpr
    | expr LPAREN exprList? RPAREN                              # callExpr
    | expr LBRACKET expr RBRACKET                              # indexExpr
    | (NOT | MINUS | STAR | AMP) expr                          # unaryExpr
    | expr (STAR | SLASH | PERCENT) expr                       # mulExpr
    | expr (PLUS | MINUS) expr                                 # addExpr
    | expr (LT | LEQ | GT | GEQ) expr                         # relExpr
    | expr (EQ | NEQ) expr                                     # eqExpr
    | expr AND expr                                            # andExpr
    | expr OR expr                                             # orExpr
    | expr QUESTION expr COLON expr                            # ternaryExpr
    | LPAREN expr RPAREN                                       # parenExpr
    | LBRACKET expr RBRACKET type LBRACE arrayInitList? RBRACE # arrayLitExpr
    | ID (INC | DEC)?                                          # idExpr
    | INT_LIT                                                  # intLit
    | FLOAT_LIT                                                # floatLit
    | STRING_LIT                                               # stringLit
    | RUNE_LIT                                                 # runeLit
    | TRUE                                                     # trueLit
    | FALSE                                                     # falseLit
    | NIL                                                      # nilLit
    ;

arrayInitList
    : arrayInitItem (COMMA arrayInitItem)* COMMA?
    ;

arrayInitItem
    : LBRACE arrayInitList? RBRACE
    | expr
    ;
