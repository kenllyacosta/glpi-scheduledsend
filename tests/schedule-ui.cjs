// SPDX-License-Identifier: GPL-3.0-or-later
// Isolated DOM contract: not a substitute for native TinyMCE/browser QA.
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require('node:path').join(__dirname,'../public/js/schedule.js'), 'utf8');

function fixture(edit = false) {
    const input = value => ({ value, disabled: false });
    const names = {
        kind: input('followup'), private: input('1'), approval_approver_id: input('71'),
        task_duration: input('120'), 'attachments[]': input('file.txt'),
        change_policy: {...input('publish'), options: [{value:'suspend'}, {value:'publish'}]},
        preset: {...input('custom'), selectedOptions:[{textContent:'Custom'}]},
        due: input('2026-12-20T10:20'), zone: input('America/Santo_Domingo'),
    };
    const wrappers = Object.fromEntries(['visibility','public','approver','duration','custom','attachments','output','preset-hint','mention-note','duration-preview'].map(k=>[k,{hidden:false}]));
    const plain = {value:'draft',id:'plain'};
    const mention = {value:'',id:'mention'};
    const modes = [
        {dataset:{ssEditor:'plain'}, disabled:false, hidden:false, querySelector:()=>plain},
        {dataset:{ssEditor:'mentions'}, disabled:true, hidden:true, querySelector:()=>mention},
    ];
    const form = {
        nodeType: 1,
        dataset: {ssKind: 'task', ssPrivate: '0'},
        matches:()=>true,
        querySelectorAll:q=>q==='[data-ss-editor]' ? modes : [],
        querySelector:q=>q.startsWith('[name=') ? names[q.slice(7,-2)] : wrappers[q.slice(9,-1)],
        addEventListener(){},
    };
    if (edit) {
        delete names.kind; delete names.private; delete names.approval_approver_id;
        modes.splice(1);
    }
    const listeners = {};
    let observer;
    const document = {
        readyState:'complete', nodeType:9, body:{}, querySelectorAll:()=>[form],
        addEventListener:(name,fn)=>{listeners[name]=fn;},
        createElement:()=>({innerHTML:'',content:{querySelectorAll:()=>[]}}),
    };
    const window = {};
    vm.runInNewContext(source,{document,window,MutationObserver:class {
        constructor(fn){observer=fn;} observe(){}
    }});
    const change=(name,value,event='change')=>{
        names[name].value=value;
        listeners[event]({target:{name,closest:()=>form}});
    };
    return {names,wrappers,form,plain,mention,modes,change,observer};
}
test('conditional controls, safety resets, body preservation and custom preset',()=>{
    const f=fixture(); const {names:n,wrappers:w,modes:m}=f;
    assert.equal(n.approval_approver_id.disabled,true);
    assert.equal(n.approval_approver_id.value,'0');
    assert.equal(n.task_duration.disabled,true);
    assert.equal(n['attachments[]'].disabled,true);
    assert.equal(w.output.textContent,'2026-12-20 10:20 · America/Santo_Domingo');
    f.change('private','0');
    assert.equal(m[0].disabled,true);
    assert.equal(m[1].disabled,false);
    assert.equal(f.mention.value,'draft');
    assert.equal(n['attachments[]'].disabled,false);
    f.mention.value='edited';
    f.change('kind','task');
    assert.equal(n.task_duration.disabled,false);
    n.task_duration.value='180';
    f.change('kind','approval');
    assert.equal(n.private.value,'0');
    assert.equal(w.visibility.hidden,true);
    assert.equal(n.task_duration.value,'0');
    assert.equal(n.approval_approver_id.disabled,false);
    assert.equal(n.change_policy.value,'suspend');
    assert.equal(n.change_policy.options[1].disabled,true);
    assert.equal(n['attachments[]'].disabled,true);
    assert.equal(m[0].disabled,false);
    assert.equal(f.plain.value,'edited');
    n.approval_approver_id.value='71';
    f.change('kind','solution');
    assert.equal(n.approval_approver_id.value,'0');
    assert.equal(n.private.value,'0');
    assert.equal(m[1].disabled,false);
    f.change('kind','followup');
    assert.equal(n.private.value,'1');
    assert.equal(n.change_policy.options[1].disabled,false);
    f.change('preset','hour');
    assert.equal(n.due.disabled,true);
    assert.equal(w.custom.hidden,true);
    f.change('preset','custom');
    assert.equal(n.due.disabled,false);
    assert.equal(n.due.value,'2026-12-20T10:20');
    f.change('zone','UTC','input');
    assert.match(w.output.textContent,/ · UTC$/);
    // Re-observing the same form must not reset entered values.
    f.observer([{addedNodes:[f.form]}]);
    assert.equal(n.zone.value,'UTC');
});
test('edit preserves fixed kind and does not reset task duration',()=>{
    const {names:n}=fixture(true);
    assert.equal(n.task_duration.disabled,false);
    assert.equal(n.task_duration.value,'120');
});
