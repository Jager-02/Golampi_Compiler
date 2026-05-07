<?php

/*
 * Generated from grammar/Golampi.g4 by ANTLR 4.13.2
 */

use Antlr\Antlr4\Runtime\Tree\ParseTreeVisitor;

/**
 * This interface defines a complete generic visitor for a parse tree produced by {@see GolampiParser}.
 */
interface GolampiVisitor extends ParseTreeVisitor
{
	/**
	 * Visit a parse tree produced by {@see GolampiParser::program()}.
	 *
	 * @param Context\ProgramContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitProgram(Context\ProgramContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::declaration()}.
	 *
	 * @param Context\DeclarationContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitDeclaration(Context\DeclarationContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::varDecl()}.
	 *
	 * @param Context\VarDeclContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitVarDecl(Context\VarDeclContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::constDecl()}.
	 *
	 * @param Context\ConstDeclContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitConstDecl(Context\ConstDeclContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::funcDecl()}.
	 *
	 * @param Context\FuncDeclContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitFuncDecl(Context\FuncDeclContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::params()}.
	 *
	 * @param Context\ParamsContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitParams(Context\ParamsContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::param()}.
	 *
	 * @param Context\ParamContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitParam(Context\ParamContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::typeList()}.
	 *
	 * @param Context\TypeListContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitTypeList(Context\TypeListContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::type()}.
	 *
	 * @param Context\TypeContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitType(Context\TypeContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::idList()}.
	 *
	 * @param Context\IdListContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitIdList(Context\IdListContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::exprList()}.
	 *
	 * @param Context\ExprListContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitExprList(Context\ExprListContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::block()}.
	 *
	 * @param Context\BlockContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitBlock(Context\BlockContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::statement()}.
	 *
	 * @param Context\StatementContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitStatement(Context\StatementContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::shortVarDecl()}.
	 *
	 * @param Context\ShortVarDeclContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitShortVarDecl(Context\ShortVarDeclContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::ifStmt()}.
	 *
	 * @param Context\IfStmtContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitIfStmt(Context\IfStmtContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::switchStmt()}.
	 *
	 * @param Context\SwitchStmtContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitSwitchStmt(Context\SwitchStmtContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::caseClause()}.
	 *
	 * @param Context\CaseClauseContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitCaseClause(Context\CaseClauseContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::defaultClause()}.
	 *
	 * @param Context\DefaultClauseContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitDefaultClause(Context\DefaultClauseContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::forStmt()}.
	 *
	 * @param Context\ForStmtContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitForStmt(Context\ForStmtContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::forClause()}.
	 *
	 * @param Context\ForClauseContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitForClause(Context\ForClauseContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::transferStmt()}.
	 *
	 * @param Context\TransferStmtContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitTransferStmt(Context\TransferStmtContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::exprStmt()}.
	 *
	 * @param Context\ExprStmtContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitExprStmt(Context\ExprStmtContext $context);

	/**
	 * Visit a parse tree produced by the `memberExpr` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\MemberExprContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitMemberExpr(Context\MemberExprContext $context);

	/**
	 * Visit a parse tree produced by the `nilLit` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\NilLitContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitNilLit(Context\NilLitContext $context);

	/**
	 * Visit a parse tree produced by the `orExpr` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\OrExprContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitOrExpr(Context\OrExprContext $context);

	/**
	 * Visit a parse tree produced by the `parenExpr` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\ParenExprContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitParenExpr(Context\ParenExprContext $context);

	/**
	 * Visit a parse tree produced by the `indexExpr` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\IndexExprContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitIndexExpr(Context\IndexExprContext $context);

	/**
	 * Visit a parse tree produced by the `arrayLitExpr` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\ArrayLitExprContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitArrayLitExpr(Context\ArrayLitExprContext $context);

	/**
	 * Visit a parse tree produced by the `stringLit` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\StringLitContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitStringLit(Context\StringLitContext $context);

	/**
	 * Visit a parse tree produced by the `trueLit` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\TrueLitContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitTrueLit(Context\TrueLitContext $context);

	/**
	 * Visit a parse tree produced by the `eqExpr` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\EqExprContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitEqExpr(Context\EqExprContext $context);

	/**
	 * Visit a parse tree produced by the `unaryExpr` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\UnaryExprContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitUnaryExpr(Context\UnaryExprContext $context);

	/**
	 * Visit a parse tree produced by the `floatLit` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\FloatLitContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitFloatLit(Context\FloatLitContext $context);

	/**
	 * Visit a parse tree produced by the `ternaryExpr` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\TernaryExprContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitTernaryExpr(Context\TernaryExprContext $context);

	/**
	 * Visit a parse tree produced by the `addExpr` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\AddExprContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitAddExpr(Context\AddExprContext $context);

	/**
	 * Visit a parse tree produced by the `runeLit` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\RuneLitContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitRuneLit(Context\RuneLitContext $context);

	/**
	 * Visit a parse tree produced by the `falseLit` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\FalseLitContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitFalseLit(Context\FalseLitContext $context);

	/**
	 * Visit a parse tree produced by the `intLit` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\IntLitContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitIntLit(Context\IntLitContext $context);

	/**
	 * Visit a parse tree produced by the `mulExpr` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\MulExprContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitMulExpr(Context\MulExprContext $context);

	/**
	 * Visit a parse tree produced by the `relExpr` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\RelExprContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitRelExpr(Context\RelExprContext $context);

	/**
	 * Visit a parse tree produced by the `callExpr` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\CallExprContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitCallExpr(Context\CallExprContext $context);

	/**
	 * Visit a parse tree produced by the `idExpr` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\IdExprContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitIdExpr(Context\IdExprContext $context);

	/**
	 * Visit a parse tree produced by the `andExpr` labeled alternative
	 * in {@see GolampiParser::expr()}.
	 *
	 * @param Context\AndExprContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitAndExpr(Context\AndExprContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::arrayInitList()}.
	 *
	 * @param Context\ArrayInitListContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitArrayInitList(Context\ArrayInitListContext $context);

	/**
	 * Visit a parse tree produced by {@see GolampiParser::arrayInitItem()}.
	 *
	 * @param Context\ArrayInitItemContext $context The parse tree.
	 *
	 * @return mixed The visitor result.
	 */
	public function visitArrayInitItem(Context\ArrayInitItemContext $context);
}